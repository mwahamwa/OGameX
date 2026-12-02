<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AllianceDepotService;
use OGame\Services\BuddyService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Throwable;

/**
 * Service orchestrant la défense groupée ACS (ACS Defend / Mission 5)
 * et le ravitaillement automatique via Dépôt de Ravitaillement pour les bots.
 */
class BotAcsDefendService
{
    /**
     * Vaisseaux de combat mobilisables pour la défense.
     *
     * @var string[]
     */
    private const COMBAT_SHIP_TYPES = [
        'light_fighter',
        'heavy_fighter',
        'cruiser',
        'battle_ship',
        'battlecruiser',
        'destroyer',
        'bomber',
        'reaper',
        'pathfinder',
    ];

    private BotFleetDispatchGuard $fleetDispatchGuard;

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private AllianceDepotService $allianceDepotService,
        private PlanetServiceFactory $planetServiceFactory,
        private BuddyService $buddyService,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null,
    ) {
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
    }

    /**
     * Coordonne la défense ACS pour un bot.
     * Détecte les attaques ennemies ciblant des alliés ou amis,
     * et envoie des flottes de renfort en stationnement (Mission 5).
     *
     * @param PlayerService $botPlayer
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function coordinateAcsDefend(
        PlayerService $botPlayer,
        string $profile,
        callable|null $logger = null,
    ): void {
        $freeSlots = $botPlayer->getFleetSlotsMax() - $botPlayer->getFleetSlotsInUse();
        if ($freeSlots <= 0) {
            return;
        }

        $botUser = User::find($botPlayer->getId());
        if ($botUser === null) {
            return;
        }

        // Récupérer les IDs des alliés et des amis
        $allyIds = [];
        if ($botUser->alliance_id !== null) {
            $allyIds = User::where('alliance_id', $botUser->alliance_id)
                ->where('id', '!=', $botUser->id)
                ->pluck('id')
                ->all();
        }

        $buddyIds = $this->buddyService->getBuddyUserIds($botUser->id);
        $protectedUserIds = array_values(array_unique(array_merge($allyIds, $buddyIds)));

        if (empty($protectedUserIds)) {
            return;
        }

        // Trouver les planètes des alliés/amis
        $protectedPlanetIds = Planet::whereIn('user_id', $protectedUserIds)
            ->pluck('id')
            ->all();

        if (empty($protectedPlanetIds)) {
            return;
        }

        $now = Date::now()->timestamp;

        // Trouver les attaques ennemies en cours vers ces planètes (mission 1 ou 2)
        $incomingAttacks = FleetMission::whereIn('mission_type', [1, 2])
            ->whereIn('planet_id_to', $protectedPlanetIds)
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('time_arrival', '>', $now)
            ->orderBy('time_arrival', 'asc')
            ->get();

        if ($incomingAttacks->isEmpty()) {
            return;
        }

        foreach ($incomingAttacks as $attack) {
            if ($freeSlots <= 0) {
                break;
            }

            // Ne pas intervenir si l'attaquant est aussi un allié ou ami (pas d'incohérence)
            if (in_array($attack->user_id, $protectedUserIds, true) || $attack->user_id === $botUser->id) {
                continue;
            }

            // Vérifier si le bot a déjà une mission ACS Defend en cours vers cette planète
            $alreadyDefending = FleetMission::where('mission_type', 5)
                ->where('user_id', $botUser->id)
                ->where('planet_id_to', $attack->planet_id_to)
                ->where('processed', 0)
                ->where('canceled', 0)
                ->exists();

            if ($alreadyDefending || $attack->planet_id_to === null) {
                continue;
            }

            $targetPlanetService = $this->planetServiceFactory->make($attack->planet_id_to, true);
            if ($targetPlanetService === null) {
                continue;
            }

            $targetCoord = $targetPlanetService->getPlanetCoordinates();
            $targetType = PlanetType::from($attack->type_to);

            // Trouver la meilleure planète du bot capable d'arriver à temps
            $timeUntilImpact = (int) $attack->time_arrival - (int) $now;

            $dispatched = $this->tryDispatchAcsDefend(
                $botPlayer,
                $targetPlanetService,
                $targetCoord,
                $targetType,
                $timeUntilImpact,
                $logger
            );

            if ($dispatched) {
                $freeSlots--;
            }
        }
    }

    /**
     * Tente d'envoyer une flotte ACS Defend depuis la meilleure planète du bot.
     *
     * @param PlayerService $botPlayer
     * @param PlanetService $targetPlanet
     * @param Coordinate $targetCoord
     * @param PlanetType $targetType
     * @param int $timeUntilImpact
     * @param (callable(string): void)|null $logger
     * @return bool
     */
    private function tryDispatchAcsDefend(
        PlayerService $botPlayer,
        PlanetService $targetPlanet,
        Coordinate $targetCoord,
        PlanetType $targetType,
        int $timeUntilImpact,
        callable|null $logger = null,
    ): bool {
        foreach ($botPlayer->planets->all() as $botPlanet) {
            $defendUnits = new UnitCollection();
            $totalCombatUnits = 0;

            foreach (self::COMBAT_SHIP_TYPES as $shipMachineName) {
                $amount = $botPlanet->getObjectAmount($shipMachineName);
                if ($amount > 0) {
                    $shipObject = ObjectService::getUnitObjectByMachineName($shipMachineName);
                    // Envoyer entre 50% et 100% de la flotte de combat disponible
                    $sendCount = (int)ceil($amount * 0.75);
                    if ($sendCount > 0) {
                        $defendUnits->addUnit($shipObject, $sendCount);
                        $totalCombatUnits += $sendCount;
                    }
                }
            }

            if ($totalCombatUnits <= 0) {
                continue;
            }

            // Calculer le temps de vol
            try {
                $guard = $this->fleetDispatchGuard->check(
                    $botPlanet,
                    $targetCoord,
                    $targetType,
                    5,
                    $defendUnits,
                    null,
                    10.0,
                    1
                );
                if (!$guard['ok'] || $guard['mission'] === null) {
                    continue;
                }

                $flightTime = $this->fleetMissionService->calculateFleetMissionDuration(
                    $botPlanet,
                    $targetCoord,
                    $defendUnits,
                    $guard['mission'],
                    10
                );

                // La flotte doit arriver avant ou à l'impact
                if ($flightTime > $timeUntilImpact) {
                    continue;
                }

                // Lancer la mission ACS Defend avec 1h de stationnement
                $mission = $this->fleetMissionService->createNewFromPlanet(
                    $botPlanet,
                    $targetCoord,
                    $targetType,
                    5,
                    $defendUnits,
                    new Resources(0, 0, 0, 0),
                    10,
                    1
                );

                PlayerService::clearFleetSlotCache();

                if ($logger) {
                    $logger("   🛡️ [ACS DEFEND] Renfort envoyé depuis {$botPlanet->getPlanetName()} vers {$targetPlanet->getPlanetName()} [{$targetCoord->asString()}] ({$totalCombatUnits} vaisseaux, arrivée dans {$flightTime}s)");
                }

                return true;
            } catch (Throwable $e) {
                $this->logJson('BOT_ACS_DEFEND_DISPATCH_ERROR', [
                    'bot_id' => $botPlayer->getId(),
                    'target_planet_id' => $targetPlanet->getPlanetId(),
                ], $e);
            }
        }

        return false;
    }

    /**
     * Gère le ravitaillement automatique des flottes alliées en stationnement
     * sur les planètes du bot via le Dépôt de Ravitaillement (Alliance Depot).
     *
     * @param PlayerService $botPlayer
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processAllianceDepotSupply(
        PlayerService $botPlayer,
        callable|null $logger = null,
    ): void {
        $now = (int) Date::now()->timestamp;

        foreach ($botPlayer->planets->all() as $planet) {
            if (!$planet->isPlanet()) {
                continue;
            }

            $depotLevel = $planet->getObjectLevel('alliance_depot');
            if ($depotLevel < 1) {
                continue;
            }

            // Only extend holding fleets when there is an active incoming hostile attack
            $hasIncomingAttack = FleetMission::where('planet_id_to', $planet->getPlanetId())
                ->whereIn('mission_type', [1, 2, 9])
                ->where('processed', 0)
                ->where('canceled', 0)
                ->where('time_arrival', '>', $now)
                ->exists();
            if (!$hasIncomingAttack) {
                continue;
            }

            $holdingFleets = $this->allianceDepotService->getHoldingFleetsWithReturnMissions($planet->getPlanetId());
            if (empty($holdingFleets)) {
                continue;
            }

            foreach ($holdingFleets as $fleetData) {
                if (!$fleetData['can_extend']) {
                    continue;
                }

                $outboundMission = $fleetData['outbound_mission'];
                $returnMission = $fleetData['return_mission'];

                // Cap total hold time at 2 hours and only extend when < 30 minutes remain
                if (($outboundMission->time_holding ?? 0) >= 7200 || ($outboundMission->time_arrival - $now) >= 1800) {
                    continue;
                }

                $cost = $this->allianceDepotService->calculateSupplyRocketCost($outboundMission, 1);
                if ($planet->deuterium()->get() >= $cost) {
                    $planet->deductResources(new Resources(0, 0, $cost, 0));
                    $success = $this->allianceDepotService->extendHoldTime($outboundMission, $returnMission, 1);
                    if ($success) {
                        $planet->save();
                        if ($logger) {
                            $logger("   🚀 [ALLIANCE DEPOT] Fusée de ravitaillement envoyée depuis {$planet->getPlanetName()} pour la flotte #{$outboundMission->id} (Coût: {$cost} deutérium)");
                        }
                    } else {
                        // Rembourser en cas d'échec
                        $planet->addResources(new Resources(0, 0, $cost, 0));
                        $planet->save();
                    }
                }
            }
        }
    }

    /**
     * Enregistre une erreur dans les logs dédiés aux bots.
     *
     * @param string $action
     * @param array<string, mixed> $context
     * @param Throwable $exception
     * @return void
     */
    private function logJson(string $action, array $context, Throwable $exception): void
    {
        $json = json_encode([
            'action' => $action,
            'context' => $context,
            'error' => $exception->getMessage(),
        ]);

        Log::channel('bots')->error($json !== false ? $json : $action);
    }
}
