<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\BuildingQueueService;
use OGame\Services\FleetMissionService;
use OGame\Services\JumpGateService;
use OGame\Services\ObjectService;
use OGame\Services\PhalanxService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Service gérant le développement autonome des installations lunaires (Base lunaire, Phalange, Porte),
 * le rapatriement de flotte par Porte de saut spatial, les scans de Phalange de capteurs
 * et les missions offensives de destruction de lune (Mission 9 / RIP).
 */
class BotMoonService
{
    private BotFleetDispatchGuard $fleetDispatchGuard;

    public function __construct(
        private BuildingQueueService $buildingQueueService,
        private FleetMissionService $fleetMissionService,
        private PlanetServiceFactory $planetServiceFactory,
        private PhalanxService $phalanxService,
        private JumpGateService $jumpGateService,
        private SettingsService $settingsService,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null,
    ) {
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
    }

    /**
     * Traite l'ensemble des actions lunaires (infrastructure, porte de saut, phalange et destruction) d'un bot.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processBotMoons(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        $this->processMoonInfrastructure($player, $profile, $logger);
        $this->processBotJumpGateTransfers($player, $profile, $logger);
        $this->processBotPhalanxScans($player, $profile, $logger);
        $this->processMoonDestruction($player, $profile, $logger);
    }

    /**
     * Gère la construction et l'évolution des bâtiments sur toutes les lunes du bot.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processMoonInfrastructure(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        $moons = $player->planets->allMoons();
        if (empty($moons)) {
            return;
        }

        $totalMoons = count($moons);

        foreach ($moons as $moon) {
            try {
                $moon->reloadPlanet();
                $moon->updateResources();

                // Vérifier si une construction est déjà en cours sur cette lune
                $queue = $this->buildingQueueService->retrieveQueueItems($moon);
                if ($queue->count() > 0) {
                    continue;
                }

                $usedFields = $moon->getBuildingCount();
                $maxFields = $moon->getPlanetFieldMax();

                $moonBaseLevel = $moon->getObjectLevel('lunar_base');
                $robotLevel = $moon->getObjectLevel('robot_factory');
                $phalanxLevel = $moon->getObjectLevel('sensor_phalanx');
                $jumpGateLevel = $moon->getObjectLevel('jump_gate');
                $shipyardLevel = $moon->getObjectLevel('shipyard');

                // 1. Sélectionner une installation lunaire légale et constructible (Base lunaire requise avant Phalange/Porte)
                $candidates = [];
                if ($moonBaseLevel < 1 || $usedFields >= $maxFields - 1 || $maxFields <= 1) {
                    $candidates[] = 'lunar_base';
                }
                if ($robotLevel < 4) {
                    $candidates[] = 'robot_factory';
                }
                if ($phalanxLevel < ($profile === 'RAIDEUR' || $profile === 'SCIENTIFIQUE' ? 5 : 3)) {
                    $candidates[] = 'sensor_phalanx';
                }
                if ($totalMoons >= 2 && $jumpGateLevel === 0 && $player->getResearchLevel('hyperspace_technology') >= 7) {
                    $candidates[] = 'jump_gate';
                }
                if ($shipyardLevel < 4) {
                    $candidates[] = 'shipyard';
                }
                if ($phalanxLevel <= $moonBaseLevel) {
                    $candidates[] = 'sensor_phalanx';
                    $candidates[] = 'lunar_base';
                } else {
                    $candidates[] = 'lunar_base';
                    $candidates[] = 'sensor_phalanx';
                }

                $targetBuilding = null;
                foreach (array_values(array_unique($candidates)) as $candidate) {
                    $candidateObj = ObjectService::getObjectByMachineName($candidate);
                    if ($candidateObj->consumesPlanetField && $usedFields >= $maxFields) {
                        continue;
                    }
                    if (!ObjectService::objectValidPlanetType($candidate, $moon)) {
                        continue;
                    }
                    if (!ObjectService::objectRequirementsMetWithQueue($candidate, $moon->getObjectLevel($candidate) + 1, $moon)) {
                        continue;
                    }
                    $targetBuilding = $candidate;
                    break;
                }

                if ($targetBuilding === null) {
                    continue;
                }

                $buildingObj = ObjectService::getObjectByMachineName($targetBuilding);
                $price = ObjectService::getObjectRawPrice($targetBuilding, $moon->getObjectLevel($targetBuilding) + 1);

                // Vérifier si la lune possède les ressources nécessaires
                if ($moon->hasResources($price)) {
                    $this->buildingQueueService->add($moon, $buildingObj->id);

                    if ($logger) {
                        $logger("   🌑 [Lune {$moon->getPlanetName()}] Construction lancée : {$buildingObj->title} (Niv. " . ($moon->getObjectLevel($targetBuilding) + 1) . ")");
                    }
                }
            } catch (Throwable $e) {
                $this->logJson('BOT_MOON_BUILD_ERROR', [
                    'moon_id' => $moon->getPlanetId(),
                    'moon_name' => $moon->getPlanetName(),
                ], $e);
            }
        }
    }

    /**
     * Rapatrie et consolide les flottes des lunes secondaires vers la lune principale via Porte de saut spatial.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processBotJumpGateTransfers(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        $moons = $player->planets->allMoons();
        if (count($moons) < 2) {
            return;
        }

        // Identifier les lunes possédant une porte de saut
        $jumpGateMoons = [];
        foreach ($moons as $moon) {
            $moon->reloadPlanet();
            if ($moon->getObjectLevel('jump_gate') >= 1) {
                $jumpGateMoons[] = $moon;
            }
        }

        if (count($jumpGateMoons) < 2) {
            return;
        }

        // Déterminer la lune principale cible (la plus avancée en chantier / plus grande flotte / plus proche du front)
        $primaryMoon = null;
        $maxMoonScore = -1;

        $transferableShips = $this->jumpGateService->getTransferableShips();

        foreach ($jumpGateMoons as $moon) {
            $shipyardLevel = $moon->getObjectLevel('shipyard');
            $phalanxLevel = $moon->getObjectLevel('sensor_phalanx');
            $shipCount = 0;
            foreach ($transferableShips as $shipName) {
                $shipCount += $moon->getObjectAmount($shipName);
            }

            // Score basé sur le niveau du chantier, phalange et vaisseaux existants
            $score = ($shipyardLevel * 10) + ($phalanxLevel * 5) + $shipCount;
            if ($score > $maxMoonScore) {
                $maxMoonScore = $score;
                $primaryMoon = $moon;
            }
        }

        if ($primaryMoon === null) {
            return;
        }

        // Vérifier si la lune principale n'est pas en cooldown
        if ($this->jumpGateService->isOnCooldown($primaryMoon)) {
            return;
        }

        // Parcourir les lunes secondaires pour transférer leurs vaisseaux vers la lune principale
        foreach ($jumpGateMoons as $sourceMoon) {
            if ($sourceMoon->getPlanetId() === $primaryMoon->getPlanetId()) {
                continue;
            }

            // Vérifier le cooldown de la lune source
            if ($this->jumpGateService->isOnCooldown($sourceMoon)) {
                continue;
            }

            // Recenser les vaisseaux disponibles à transférer
            $shipsToTransfer = [];
            $totalShipsCount = 0;

            foreach ($transferableShips as $shipName) {
                $amount = $sourceMoon->getObjectAmount($shipName);
                if ($amount > 0) {
                    $shipsToTransfer[$shipName] = $amount;
                    $totalShipsCount += $amount;
                }
            }

            if ($totalShipsCount === 0) {
                continue;
            }

            try {
                $success = $this->jumpGateService->transferShips($sourceMoon, $primaryMoon, $shipsToTransfer);
                if ($success) {
                    $this->jumpGateService->setCooldown($sourceMoon, $primaryMoon);

                    if ($logger) {
                        $logger("   🌀 [Porte de saut spatial] Transfert instantané de {$totalShipsCount} vaisseaux de [{$sourceMoon->getPlanetCoordinates()->asString()}] vers [{$primaryMoon->getPlanetCoordinates()->asString()}]");
                    }

                    $this->logJson('BOT_JUMP_GATE_TRANSFER', [
                        'source_moon' => $sourceMoon->getPlanetName(),
                        'target_moon' => $primaryMoon->getPlanetName(),
                        'ships_count' => $totalShipsCount,
                        'ships' => $shipsToTransfer,
                    ]);

                    // La lune cible est désormais en cooldown, on ne peut plus recevoir d'autre saut ce tour-ci
                    break;
                }
            } catch (Throwable $e) {
                $this->logJson('BOT_JUMP_GATE_ERROR', [
                    'source_moon' => $sourceMoon->getPlanetName(),
                    'target_moon' => $primaryMoon->getPlanetName(),
                ], $e);
            }
        }
    }

    /**
     * Utilise la phalange de capteurs pour scanner les mouvements de flotte ennemis et détecter des opportunités.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processBotPhalanxScans(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        $moons = $player->planets->allMoons();
        if (empty($moons)) {
            return;
        }

        $botUser = $player->getUser();
        $botUserId = $botUser->id;
        $botAllianceId = $botUser->alliance_id;
        $scanCost = $this->phalanxService->getScanCost();

        foreach ($moons as $moon) {
            try {
                $moon->reloadPlanet();
                $phalanxLevel = $moon->getObjectLevel('sensor_phalanx');
                if ($phalanxLevel < 1) {
                    continue;
                }

                // Vérifier si la lune a assez de deutérium pour au moins un scan (5 000)
                if (!$this->phalanxService->hasEnoughDeuterium($moon->deuterium()->get())) {
                    continue;
                }

                $moonCoords = $moon->getPlanetCoordinates();
                $maxRange = $this->phalanxService->calculatePhalanxRange($phalanxLevel, $botUserId);

                $minSystem = max(1, $moonCoords->system - $maxRange);
                $maxSystem = min($this->settingsService->numberOfSystems(), $moonCoords->system + $maxRange);

                // Rechercher les planètes ennemies à portée
                $enemyPlanets = Planet::where('galaxy', $moonCoords->galaxy)
                    ->whereBetween('system', [$minSystem, $maxSystem])
                    ->where('planet_type', PlanetType::Planet->value)
                    ->where('user_id', '!=', $botUserId)
                    ->where('destroyed', 0)
                    ->orderByRaw('ABS(CAST(`system` AS SIGNED) - ?) ASC, ABS(CAST(`planet` AS SIGNED) - ?) ASC', [$moonCoords->system, $moonCoords->position])
                    ->limit(5)
                    ->get();

                $scannedCount = 0;
                foreach ($enemyPlanets as $targetPlanetModel) {
                    if ($scannedCount >= 2 || !$this->phalanxService->hasEnoughDeuterium($moon->deuterium()->get())) {
                        break;
                    }

                    $targetUserId = $targetPlanetModel->user_id;
                    if ($targetUserId !== null) {
                        $targetUser = User::find($targetUserId);
                        if ($targetUser === null || $targetUser->vacation_mode) {
                            continue;
                        }

                        // Admin players are protected only if the setting is enabled
                        if ($this->settingsService->botProtectAdmins() && $targetUser->hasRole('admin')) {
                            continue;
                        }

                        if ($botAllianceId !== null && $targetUser->alliance_id !== null && $targetUser->alliance_id === $botAllianceId) {
                            continue;
                        }
                    }

                    $targetCoord = new Coordinate($targetPlanetModel->galaxy, $targetPlanetModel->system, $targetPlanetModel->planet);
                    if (!$this->phalanxService->canScanTarget($moonCoords->galaxy, $moonCoords->system, $phalanxLevel, $targetCoord, $botUserId)) {
                        continue;
                    }

                    // Déduire le coût en deutérium et sauvegarder
                    $moon->deductResources(new Resources(0, 0, $scanCost, 0));
                    $moon->save();

                    // Scanner les flottes actives
                    $scanResults = $this->phalanxService->scanPlanetFleets($targetPlanetModel->id, $botUserId);
                    $scannedCount++;

                    $incomingCount = count($scanResults);
                    if ($logger) {
                        $logger("   👁️ [Phalange Niv.{$phalanxLevel}] Scan de la planète [{$targetCoord->asString()}] ({$targetPlanetModel->name}) : {$incomingCount} mouvement(s) de flotte détecté(s)");
                    }

                    $this->logJson('BOT_PHALANX_SCAN', [
                        'moon' => $moon->getPlanetName(),
                        'target' => $targetCoord->asString(),
                        'target_planet_id' => $targetPlanetModel->id,
                        'incoming_fleets_count' => $incomingCount,
                    ]);

                    // Si des flottes de retour ou transports chargés sont détectés et que le bot est offensif,
                    // évaluer une opportunité d'attaque
                    if ($incomingCount > 0 && ($profile === 'RAIDEUR' || $profile === 'AGRESSIF' || $profile === 'GENERALISTE')) {
                        $this->evaluatePhalanxTargetOpportunity($player, $moon, $targetPlanetModel, $targetCoord, $scanResults, $logger);
                    }
                }
            } catch (Throwable $e) {
                $this->logJson('BOT_PHALANX_ERROR', [
                    'moon_id' => $moon->getPlanetId(),
                    'moon_name' => $moon->getPlanetName(),
                ], $e);
            }
        }
    }

    /**
     * Évalue si les informations obtenues via la phalange permettent de lancer un raid rentable.
     *
     * @param PlayerService $player
     * @param PlanetService $moon
     * @param Planet $targetPlanetModel
     * @param Coordinate $targetCoord
     * @param array<int, array<string, mixed>> $scanResults
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function evaluatePhalanxTargetOpportunity(
        PlayerService $player,
        PlanetService $moon,
        Planet $targetPlanetModel,
        Coordinate $targetCoord,
        array $scanResults,
        callable|null $logger = null
    ): void {
        $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        // Vérifier s'il n'y a pas déjà une mission d'attaque en cours vers cette cible
        $hasActiveAttack = FleetMission::where('user_id', $player->getId())
            ->where('galaxy_to', $targetCoord->galaxy)
            ->where('system_to', $targetCoord->system)
            ->where('position_to', $targetCoord->position)
            ->where('mission_type', 1) // Attack
            ->where('processed', 0)
            ->where('canceled', 0)
            ->exists();

        if ($hasActiveAttack) {
            return;
        }

        // Calculer les ressources transportées par les flottes entrantes
        $detectedMetal = 0;
        $detectedCrystal = 0;
        $detectedDeut = 0;

        foreach ($scanResults as $mission) {
            if (isset($mission['resources'])) {
                $res = $mission['resources'];
                if ($res instanceof Resources) {
                    $detectedMetal += (int)$res->metal->get();
                    $detectedCrystal += (int)$res->crystal->get();
                    $detectedDeut += (int)$res->deuterium->get();
                } elseif (is_array($res)) {
                    $detectedMetal += (int)($res['metal'] ?? 0);
                    $detectedCrystal += (int)($res['crystal'] ?? 0);
                    $detectedDeut += (int)($res['deuterium'] ?? 0);
                }
            }
        }

        $totalDetectedLoot = $detectedMetal + $detectedCrystal + $detectedDeut;
        if ($totalDetectedLoot < 10000) {
            return;
        }

        // Guard against blind phalanx raids into overwhelmingly stronger fleets or known bunkers
        $botMilitary = (int) (Highscore::where('player_id', $player->getId())->value('military_built') ?? 0);
        $targetMilitary = (int) (Highscore::where('player_id', $targetPlanetModel->user_id)->value('military_built') ?? 0);
        if ($targetMilitary > max(5000, (int) round($botMilitary * 1.5))) {
            return;
        }

        $recentReportIds = Message::where('user_id', $player->getId())
            ->whereNotNull('espionage_report_id')
            ->where('created_at', '>=', Date::now()->subHours(24))
            ->pluck('espionage_report_id');
        if ($recentReportIds->isNotEmpty()) {
            $latestReport = EspionageReport::whereIn('id', $recentReportIds)
                ->where('planet_galaxy', $targetCoord->galaxy)
                ->where('planet_system', $targetCoord->system)
                ->where('planet_position', $targetCoord->position)
                ->orderByDesc('id')
                ->first();
            if ($latestReport !== null) {
                $knownDefense = array_sum(is_array($latestReport->defense) ? $latestReport->defense : [])
                    + array_sum(is_array($latestReport->ships) ? $latestReport->ships : []);
                if ($knownDefense > 50) {
                    return;
                }
            }
        }

        // Trouver la planète ou lune du bot la plus appropriée pour attaquer (possédant des vaisseaux de combat et transport)
        $launchPlanet = null;
        $unitsToSend = new UnitCollection();

        $candidateOrigins = array_merge([$moon], $player->planets->allPlanets());
        foreach ($candidateOrigins as $origin) {
            $origin->reloadPlanet();
            $largeCargo = $origin->getObjectAmount('large_cargo');
            $smallCargo = $origin->getObjectAmount('small_cargo');
            $cruiser = $origin->getObjectAmount('cruiser');
            $battleship = $origin->getObjectAmount('battle_ship');

            if (($largeCargo + $smallCargo) > 0 && ($cruiser + $battleship) > 0) {
                $launchPlanet = $origin;
                if ($battleship > 0) {
                    $unitsToSend->addUnit(ObjectService::getUnitObjectByMachineName('battle_ship'), min(5, $battleship));
                }
                if ($cruiser > 0) {
                    $unitsToSend->addUnit(ObjectService::getUnitObjectByMachineName('cruiser'), min(5, $cruiser));
                }
                if ($largeCargo > 0) {
                    $unitsToSend->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), min(10, $largeCargo));
                } elseif ($smallCargo > 0) {
                    $unitsToSend->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), min(20, $smallCargo));
                }
                break;
            }
        }

        if ($launchPlanet === null || $unitsToSend->getAmount() === 0) {
            return;
        }

        if (!$this->fleetDispatchGuard->canDispatch($launchPlanet, $targetCoord, PlanetType::Planet, 1, $unitsToSend, null, 10.0, 0)) {
            return;
        }

        try {
            $this->fleetMissionService->createNewFromPlanet(
                planet: $launchPlanet,
                targetCoordinate: $targetCoord,
                targetType: PlanetType::Planet,
                missionType: 1, // Attack
                units: $unitsToSend,
                resources: new Resources(0, 0, 0, 0),
                speedPercent: 10.0,
                holdingHours: 0,
                parent_id: 0,
                retreatAfterDefenderRetreat: false
            );

            PlayerService::clearFleetSlotCache();

            if ($logger) {
                $logger("   ⚔️ [Raid Phalange] Attaque opportuniste lancée depuis {$launchPlanet->getPlanetName()} vers {$targetCoord->asString()} suite à détection de flottes chargées !");
            }

            $this->logJson('BOT_PHALANX_OPPORTUNITY_ATTACK', [
                'origin' => $launchPlanet->getPlanetName(),
                'target' => $targetCoord->asString(),
                'detected_loot' => $totalDetectedLoot,
            ]);
        } catch (Throwable $e) {
            $this->logJson('BOT_PHALANX_ATTACK_ERROR', [
                'origin' => $launchPlanet->getPlanetName(),
                'target' => $targetCoord->asString(),
            ], $e);
        }
    }

    /**
     * Recherche les lunes ennemies et lance des missions de destruction (Mission 9 / RIP).
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processMoonDestruction(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        // Seuls les profils offensifs et raideurs planifient la destruction de lune
        if ($profile !== 'RAIDEUR' && $profile !== 'AGRESSIF' && $profile !== 'GENERALISTE') {
            return;
        }

        $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        // Trouver une planète ou lune d'origine possédant au moins 1 RIP (Deathstar)
        $originPlanet = null;
        $availableDeathstars = 0;

        foreach ($player->planets->all() as $planetOrMoon) {
            $planetOrMoon->reloadPlanet();
            $ripAmount = $planetOrMoon->getObjectAmount('deathstar');
            if ($ripAmount > 0) {
                $originPlanet = $planetOrMoon;
                $availableDeathstars = $ripAmount;
                break;
            }
        }

        if ($originPlanet === null || $availableDeathstars <= 0) {
            return;
        }

        $originCoords = $originPlanet->getPlanetCoordinates();
        $botAllianceId = $player->getUser()->alliance_id;

        // Scanner les lunes ennemies dans un rayon de 15 systèmes et trier par proximité
        $minSystem = max(1, $originCoords->system - 15);
        $maxSystem = min(499, $originCoords->system + 15);

        $enemyMoons = Planet::where('galaxy', $originCoords->galaxy)
            ->whereBetween('system', [$minSystem, $maxSystem])
            ->where('planet_type', PlanetType::Moon->value)
            ->where('user_id', '!=', $player->getId())
            ->where('destroyed', 0)
            ->orderByRaw('ABS(CAST(`system` AS SIGNED) - ?) ASC, ABS(CAST(`planet` AS SIGNED) - ?) ASC', [$originCoords->system, $originCoords->position])
            ->get();

        foreach ($enemyMoons as $targetMoonModel) {
            $targetUserId = $targetMoonModel->user_id;

            // Vérifier alliance et protection admin
            if ($targetUserId !== null) {
                $targetUser = User::find($targetUserId);
                if ($targetUser !== null) {
                    // Admin players are protected only if the setting is enabled
                    if ($this->settingsService->botProtectAdmins() && $targetUser->hasRole('admin')) {
                        continue;
                    }
                    if ($botAllianceId !== null && $targetUser->alliance_id !== null && $targetUser->alliance_id === $botAllianceId) {
                        continue;
                    }
                }
            }

            // Vérifier s'il y a déjà une mission de destruction en cours vers cette lune
            $hasActiveMission = FleetMission::where('user_id', $player->getId())
                ->where('mission_type', 9) // Moon Destruction
                ->where('galaxy_to', $targetMoonModel->galaxy)
                ->where('system_to', $targetMoonModel->system)
                ->where('position_to', $targetMoonModel->planet)
                ->where('processed', 0)
                ->where('canceled', 0)
                ->exists();

            if ($hasActiveMission) {
                continue;
            }

            $targetCoord = new Coordinate($targetMoonModel->galaxy, $targetMoonModel->system, $targetMoonModel->planet);
            $targetMoonService = $this->planetServiceFactory->makeMoonForCoordinate($targetCoord);
            if ($targetMoonService === null) {
                continue;
            }

            // Composer la flotte de destruction : 1 à 3 RIPs + escorte disponible
            $ripObj = ObjectService::getUnitObjectByMachineName('deathstar');
            $ripsToSend = min($availableDeathstars, 3);

            $units = new UnitCollection();
            $units->addUnit($ripObj, $ripsToSend);

            // Ajouter des croiseurs ou traqueurs en escorte si disponibles
            foreach (['battlecruiser', 'battle_ship', 'destroyer'] as $escortShip) {
                $shipCount = $originPlanet->getObjectAmount($escortShip);
                if ($shipCount > 0) {
                    $shipObj = ObjectService::getUnitObjectByMachineName($escortShip);
                    $units->addUnit($shipObj, min(5, $shipCount));
                }
            }

            if (!$this->fleetDispatchGuard->canDispatch($originPlanet, $targetCoord, PlanetType::Moon, 9, $units, null, 10.0, 0)) {
                continue;
            }

            try {
                $this->fleetMissionService->createNewFromPlanet(
                    planet: $originPlanet,
                    targetCoordinate: $targetCoord,
                    targetType: PlanetType::Moon,
                    missionType: 9, // Moon Destruction
                    units: $units,
                    resources: new Resources(0, 0, 0, 0),
                    speedPercent: 10.0,
                    holdingHours: 0,
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );

                PlayerService::clearFleetSlotCache();

                if ($logger) {
                    $logger("   🌑💥 Mission de destruction de lune lancée : {$ripsToSend}x RIPs vers [{$targetCoord->asString()}] (Lune de {$targetMoonModel->name})");
                }

                break; // 1 mission de destruction par tour
            } catch (Throwable $e) {
                $this->logJson('BOT_MOON_DESTRUCTION_ERROR', [
                    'origin' => $originPlanet->getPlanetName(),
                    'target' => $targetCoord->asString(),
                ], $e);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $logEntry = array_merge([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
        ], $data);

        if ($exception !== null) {
            $logEntry['exception'] = $exception->getMessage();
        }

        $json = json_encode($logEntry, JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}
