<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\FleetUnion;
use OGame\Models\Message;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\FleetUnionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Service orchestrant les attaques groupées ACS (Alliance Combat Strike)
 * entre bots d'une même alliance.
 *
 * Principe :
 *  1. Un bot RAIDEUR identifie une cible trop défendue pour un raid solo.
 *  2. Il lance une mission d'attaque (type 1) qui est convertie en union ACS (type 2).
 *  3. Les autres bots de la même alliance ayant des slots libres rejoignent l'union.
 */
class BotAcsService
{
    /**
     * Ressources minimales (butin 50%) sur la cible pour déclencher un ACS.
     */
    private const MIN_ACS_TARGET_LOOT = 50000;

    /**
     * Défenses/vaisseaux minimum chez la cible pour que l'ACS soit nécessaire
     * (cibles sans défense sont gérées en raid solo par BotCombatService).
     */
    private const MIN_DEFENDED_UNITS = 50;

    /**
     * Profils éligibles à initier un ACS.
     *
     * @var string[]
     */
    private const INITIATOR_PROFILES = [
        BotTurnService::PROFILE_RAIDER,
    ];

    private BotFleetDispatchGuard $fleetDispatchGuard;

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private FleetUnionService $fleetUnionService,
        private BotCombatService $botCombatService,
        private SettingsService $settingsService,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null,
    ) {
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
    }

    /**
     * Orchestre les attaques ACS pour un bot initiateur potentiel.
     *
     * Appelé une fois par cycle global, après la boucle par planète.
     * - Vérifie que le bot est un profil RAIDEUR.
     * - Cherche la meilleure cible ACS parmi les rapports d'espionnage.
     * - Lance l'attaque initiatrice et crée l'union.
     * - Invite les bots alliés disponibles à rejoindre.
     *
     * @param PlayerService $initiator
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function coordinateAcsAttacks(
        PlayerService $initiator,
        string $profile,
        callable|null $logger = null,
    ): void {
        // Seuls les RAIDEURS initient des ACS
        if (!in_array($profile, self::INITIATOR_PROFILES, true)) {
            return;
        }

        // Minimum 2 slots libres (1 pour l'attaque, 1 de réserve)
        $freeSlots = $initiator->getFleetSlotsMax() - $initiator->getFleetSlotsInUse();
        if ($freeSlots < 2) {
            return;
        }

        $initiatorUser = User::find($initiator->getId());
        if ($initiatorUser === null || $initiatorUser->alliance_id === null) {
            return;
        }

        // Trouver la meilleure planète pour lancer l'attaque (celle avec le plus de vaisseaux)
        $bestPlanet = $this->findBestAttackPlanet($initiator);
        if ($bestPlanet === null) {
            return;
        }

        // Chercher une cible ACS
        $acsTarget = $this->findAcsTarget($initiator, $bestPlanet);
        if ($acsTarget === null) {
            return;
        }

        try {
            $mission = $this->launchInitiatorMission($initiator, $bestPlanet, $acsTarget, $logger);
            if ($mission === null) {
                return;
            }

            // Convertir la mission d'attaque en union ACS
            $union = $this->fleetUnionService->createUnion($mission, 'ACS-BOT');

            if ($logger) {
                $logger("   ⚔️ [ACS] Union créée (ID: {$union->id}) vers {$acsTarget['coordinate']->asString()} — Butin estimé: " . number_format($acsTarget['total_loot']));
            }

            // Inviter les bots alliés à rejoindre l'union
            $this->inviteAllyBots($initiatorUser, $union, $logger);
        } catch (Throwable $e) {
            $this->logJson('BOT_ACS_COORDINATE_ERROR', [
                'initiator_id' => $initiator->getId(),
                'profile' => $profile,
            ], $e);
        }
    }

    /**
     * Tente de rejoindre une union ACS existante créée par un bot allié.
     *
     * @param PlayerService $supporter Le bot qui rejoint
     * @param FleetUnion $union L'union à rejoindre
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function tryJoinUnion(
        PlayerService $supporter,
        FleetUnion $union,
        callable|null $logger = null,
    ): void {
        $freeSlots = $supporter->getFleetSlotsMax() - $supporter->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        // 1. Valider que l'union n'est ni saturée ni expirée avant toute création
        if ($union->hasReachedMaxFleets() || $union->hasReachedMaxPlayers()) {
            return;
        }

        $now = (int) Date::now()->timestamp;
        if ($union->time_arrival <= ($now + 10)) {
            return;
        }

        // Trouver la meilleure planète du supporter pour envoyer une flotte
        $bestPlanet = $this->findBestAttackPlanet($supporter);
        if ($bestPlanet === null) {
            return;
        }

        $targetCoord = new Coordinate($union->galaxy_to, $union->system_to, $union->position_to);

        // Construire une petite escorte de soutien
        $units = $this->buildSupportFleet($bestPlanet);
        if ($units->getAmount() === 0) {
            return;
        }

        // 2. Valider le temps de vol, carburant, capacité et légalité AVANT de lancer la mission
        $targetType = PlanetType::from($union->planet_type_to);
        $guard = $this->fleetDispatchGuard->check($bestPlanet, $targetCoord, $targetType, 1, $units, null, 10.0, 0);
        if (!$guard['ok'] || $guard['mission'] === null) {
            return;
        }

        $flightTime = $this->fleetMissionService->calculateFleetMissionDuration($bestPlanet, $targetCoord, $units, $guard['mission'], 10.0);
        $arrivalTime = $now + $flightTime;
        $maxArrival = $union->time_arrival + $this->fleetUnionService->getMaxDelayTime($union);
        if ($arrivalTime > $maxArrival) {
            return;
        }

        try {
            DB::transaction(function () use ($bestPlanet, $targetCoord, $union, $units, $supporter, $logger): void {
                if ($union->hasReachedMaxFleets() || $union->hasReachedMaxPlayers()) {
                    return;
                }

                // Créer la mission d'attaque standard (joinUnion() la convertira en ACS Attack type 2)
                $mission = $this->fleetMissionService->createNewFromPlanet(
                    planet: $bestPlanet,
                    targetCoordinate: $targetCoord,
                    targetType: PlanetType::from($union->planet_type_to),
                    missionType: 1,
                    units: $units,
                    resources: new Resources(0, 0, 0, 0),
                    speedPercent: 10.0,
                    holdingHours: 0,
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );

                // Rejoindre l'union (valide ally/buddy, délai 30%, etc.)
                $this->fleetUnionService->joinUnion($union, $mission);
                PlayerService::clearFleetSlotCache();

                if ($logger) {
                    $logger("   🤝 [ACS] Bot {$supporter->getUsername()} a rejoint l'union {$union->id} avec {$units->getAmount()} vaisseaux");
                }
            }, 3);
        } catch (Throwable $e) {
            $this->logJson('BOT_ACS_JOIN_ERROR', [
                'supporter_id' => $supporter->getId(),
                'union_id' => $union->id,
            ], $e);
        }
    }

    /**
     * Recherche la meilleure cible ACS parmi les rapports d'espionnage récents (< 48h).
     *
     * Critères :
     * - Butin estimé (50%) ≥ MIN_ACS_TARGET_LOOT
     * - Défenses/vaisseaux ≥ MIN_DEFENDED_UNITS (sinon raid solo suffisant)
     * - Pas d'attaque/ACS déjà en cours vers cette cible
     * - Pas un membre de la même alliance
     *
     * @param PlayerService $initiator
     * @param PlanetService $planet Planète de référence pour le calcul de distance
     * @return array{coordinate: Coordinate, planet_type: int, units: UnitCollection, total_loot: int, total_defense: int}|null
     */
    public function findAcsTarget(PlayerService $initiator, PlanetService $planet): array|null
    {
        $reportIds = Message::where('user_id', $initiator->getId())
            ->whereNotNull('espionage_report_id')
            ->where('created_at', '>=', Date::now()->subHours(12))
            ->pluck('espionage_report_id')
            ->toArray();

        if (empty($reportIds)) {
            return null;
        }

        $reports = EspionageReport::whereIn('id', $reportIds)
            ->orderBy('created_at', 'desc')
            ->get();

        // Dédupliquer par coordonnées (garder le plus récent)
        $latestReports = [];
        foreach ($reports as $report) {
            $key = "{$report->planet_galaxy}:{$report->planet_system}:{$report->planet_position}:{$report->planet_type}";
            if (!isset($latestReports[$key])) {
                $latestReports[$key] = $report;
            }
        }

        $initiatorAllianceId = $initiator->getUser()->alliance_id;
        $bestTarget = null;
        $highestScore = -1.0;

        foreach ($latestReports as $report) {
            // Ne pas attaquer les alliés ni les admins
            if ($report->planet_user_id !== null) {
                $targetUser = User::find($report->planet_user_id);
                if ($targetUser !== null) {
                    // Admin players are protected only if the setting is enabled
                    if ($this->settingsService->botProtectAdmins() && $targetUser->hasRole('admin')) {
                        continue;
                    }
                    if ($initiatorAllianceId !== null && $targetUser->alliance_id !== null && $targetUser->alliance_id === $initiatorAllianceId) {
                        continue;
                    }
                }
            }

            // Pas d'attaque ou d'ACS déjà en vol vers cette cible
            $hasActiveAttack = FleetMission::where('user_id', $initiator->getId())
                ->where('galaxy_to', $report->planet_galaxy)
                ->where('system_to', $report->planet_system)
                ->where('position_to', $report->planet_position)
                ->whereIn('mission_type', [1, 2])
                ->where('processed', 0)
                ->where('canceled', 0)
                ->exists();

            if ($hasActiveAttack) {
                continue;
            }

            // Calcul du butin estimé (pillage standard 50%)
            $metal = (int)($report->resources['metal'] ?? 0);
            $crystal = (int)($report->resources['crystal'] ?? 0);
            $deut = (int)($report->resources['deuterium'] ?? 0);
            $totalLoot = (int)(($metal + $crystal + $deut) * 0.5);

            if ($totalLoot < self::MIN_ACS_TARGET_LOOT) {
                continue;
            }

            // Rejeter les rapports sans détection flotte/défense (éviter les suicides aveugles)
            if (!is_array($report->defense) || !is_array($report->ships)) {
                continue;
            }

            // La cible doit être suffisamment défendue pour nécessiter l'ACS
            $totalDefense = array_sum($report->defense) + array_sum($report->ships);
            if ($totalDefense < self::MIN_DEFENDED_UNITS) {
                continue;
            }

            // Si le bot peut vaincre seul la cible, pas besoin d'ACS (le raid solo s'en charge)
            if ($this->botCombatService->canBotSoloAttack(['units' => $report->defense, 'ships' => $report->ships], $planet, $initiator)) {
                continue;
            }

            $targetCoord = new Coordinate($report->planet_galaxy, $report->planet_system, $report->planet_position);
            $distance = $this->fleetMissionService->calculateFleetMissionDistance($planet, $targetCoord);
            $score = (float)($totalLoot / max(1, $distance / 100));

            if ($score > $highestScore) {
                $highestScore = $score;
                $units = $this->buildInitiatorFleet($planet);

                $bestTarget = [
                    'coordinate' => $targetCoord,
                    'planet_type' => $report->planet_type,
                    'units' => $units,
                    'total_loot' => $totalLoot,
                    'total_defense' => $totalDefense,
                ];
            }
        }

        return $bestTarget;
    }

    /**
     * Recherche la planète du bot avec le plus grand potentiel de combat.
     *
     * @param PlayerService $player
     * @return PlanetService|null
     */
    private function findBestAttackPlanet(PlayerService $player): PlanetService|null
    {
        $bestPlanet = null;
        $maxShips = 0;

        foreach ($player->planets->allPlanets() as $planetService) {
            $ships = $planetService->getObjectAmount('battle_ship')
                + $planetService->getObjectAmount('battlecruiser')
                + $planetService->getObjectAmount('cruiser')
                + $planetService->getObjectAmount('heavy_fighter')
                + $planetService->getObjectAmount('light_fighter');

            if ($ships > $maxShips) {
                $maxShips = $ships;
                $bestPlanet = $planetService;
            }
        }

        // Fallback : n'importe quelle planète avec des vaisseaux de transport
        if ($bestPlanet === null) {
            foreach ($player->planets->allPlanets() as $planetService) {
                $cargo = $planetService->getObjectAmount('large_cargo') + $planetService->getObjectAmount('small_cargo');
                if ($cargo > 0) {
                    $bestPlanet = $planetService;
                    break;
                }
            }
        }

        return $bestPlanet;
    }

    /**
     * Construit la flotte d'attaque initiatrice pour un ACS (50% des vaisseaux de combat).
     *
     * @param PlanetService $planet
     * @return UnitCollection
     */
    private function buildInitiatorFleet(PlanetService $planet): UnitCollection
    {
        $units = new UnitCollection();

        $combatShips = ['battle_ship', 'battlecruiser', 'cruiser', 'heavy_fighter', 'light_fighter'];
        foreach ($combatShips as $ship) {
            $amount = $planet->getObjectAmount($ship);
            if ($amount > 0) {
                $sendAmount = max(1, (int)ceil($amount * 0.5));
                $units->addUnit(ObjectService::getUnitObjectByMachineName($ship), $sendAmount);
            }
        }

        // Quelques transporteurs pour le butin
        $largeCargo = $planet->getObjectAmount('large_cargo');
        if ($largeCargo > 0) {
            $units->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), min($largeCargo, 10));
        } elseif ($planet->getObjectAmount('small_cargo') > 0) {
            $smallCargo = $planet->getObjectAmount('small_cargo');
            $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), min($smallCargo, 20));
        }

        return $units;
    }

    /**
     * Construit la flotte de soutien pour un bot rejoignant une union ACS.
     * Envoie 30% de chaque type de vaisseau de combat disponible (sans suicide d'unité isolée).
     *
     * @param PlanetService $planet
     * @return UnitCollection
     */
    private function buildSupportFleet(PlanetService $planet): UnitCollection
    {
        $units = new UnitCollection();

        $combatShips = ['battle_ship', 'battlecruiser', 'cruiser', 'heavy_fighter', 'light_fighter'];
        foreach ($combatShips as $ship) {
            $amount = $planet->getObjectAmount($ship);
            if ($amount <= 0) {
                continue;
            }

            $isCapital = in_array($ship, ['battle_ship', 'battlecruiser', 'cruiser'], true);
            $sendAmount = ($isCapital && $amount >= 3)
                ? max(1, (int) floor($amount * 0.3))
                : (int) floor($amount * 0.3);
            if ($sendAmount > 0) {
                $units->addUnit(ObjectService::getUnitObjectByMachineName($ship), $sendAmount);
            }
        }

        return $units;
    }

    /**
     * Lance la mission d'attaque initiatrice pour l'ACS.
     *
     * @param PlayerService $initiator
     * @param PlanetService $planet
     * @param array{coordinate: Coordinate, planet_type: int, units: UnitCollection, total_loot: int, total_defense: int} $target
     * @param (callable(string): void)|null $logger
     * @return FleetMission|null
     */
    private function launchInitiatorMission(
        PlayerService $initiator,
        PlanetService $planet,
        array $target,
        callable|null $logger = null,
    ): FleetMission|null {
        $units = $target['units'];
        if ($units->getAmount() === 0) {
            return null;
        }

        $combatCount = 0;
        $combatPower = 0.0;
        foreach ($units->units as $unitEntry) {
            $name = $unitEntry->unitObject->machine_name;
            $qty = $unitEntry->amount;
            $weight = match ($name) {
                'battle_ship', 'battlecruiser', 'destroyer', 'bomber', 'reaper' => 15.0,
                'cruiser' => 7.0,
                'heavy_fighter' => 2.5,
                'light_fighter' => 1.0,
                default => 0.0,
            };
            if ($weight > 0.0 && $qty > 0) {
                $combatCount += $qty;
                $combatPower += $qty * $weight;
            }
        }

        if ($combatCount < 5 || $combatPower < max(20.0, $target['total_defense'] * 0.25)) {
            return null;
        }

        $targetType = PlanetType::from($target['planet_type']);
        if (!$this->fleetDispatchGuard->canDispatch($planet, $target['coordinate'], $targetType, 1, $units, null, 10.0, 0)) {
            if ($logger) {
                $logger("   ⛽ [ACS] Conditions de lancement ACS non remplies depuis {$planet->getPlanetName()}");
            }
            return null;
        }

        $mission = $this->fleetMissionService->createNewFromPlanet(
            planet: $planet,
            targetCoordinate: $target['coordinate'],
            targetType: $targetType,
            missionType: 1, // Attack — sera convertie en ACS Attack (type 2) par createUnion()
            units: $units,
            resources: new Resources(0, 0, 0, 0),
            speedPercent: 10.0,
            holdingHours: 0,
            parent_id: 0,
            retreatAfterDefenderRetreat: false
        );

        PlayerService::clearFleetSlotCache();

        return $mission;
    }

    /**
     * Cherche les bots alliés disponibles et les invite à rejoindre l'union ACS.
     *
     * @param User $initiatorUser
     * @param FleetUnion $union
     * @param (callable(string): void)|null $logger
     * @return void
     */
    private function inviteAllyBots(User $initiatorUser, FleetUnion $union, callable|null $logger = null): void
    {
        if ($initiatorUser->alliance_id === null) {
            return;
        }

        // Récupérer tous les bots de la même alliance (hors initiateur)
        $allyBots = User::where('is_bot', true)
            ->where('alliance_id', $initiatorUser->alliance_id)
            ->where('id', '!=', $initiatorUser->id)
            ->get();

        foreach ($allyBots as $allyBot) {
            // Arrêter si l'union est pleine
            $union->refresh();
            if ($union->hasReachedMaxFleets() || $union->hasReachedMaxPlayers()) {
                break;
            }

            try {
                /** @var PlayerService $allyPlayerService */
                $allyPlayerService = app(PlayerService::class);
                $allyPlayerService->load($allyBot->id);

                $freeSlots = $allyPlayerService->getFleetSlotsMax() - $allyPlayerService->getFleetSlotsInUse();
                if ($freeSlots <= 0) {
                    continue;
                }

                $this->tryJoinUnion($allyPlayerService, $union, $logger);
            } catch (Throwable $e) {
                $this->logJson('BOT_ACS_INVITE_ERROR', [
                    'ally_bot_id' => $allyBot->id,
                    'union_id' => $union->id,
                ], $e);
            }
        }
    }

    /**
     * @param string $eventType
     * @param array<string, mixed> $data
     * @param Throwable|null $exception
     * @return void
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $payload = array_merge(['event' => $eventType, 'timestamp' => now()->format('Y-m-d H:i:s')], $data);
        if ($exception !== null) {
            $payload['error'] = $exception->getMessage();
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->error($json);
        }
    }
}
