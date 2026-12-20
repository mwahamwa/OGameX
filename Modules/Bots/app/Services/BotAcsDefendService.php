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
 * Orchestrates ACS Defend (Mission 5) group defense and automated
 * Alliance Depot supply rockets for bots.
 */
class BotAcsDefendService
{
    /**
     * Combat ships eligible for defensive dispatch.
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
     * Coordinates ACS Defend missions for a bot.
     * Detects hostile attacks targeting allies or buddies and dispatches holding reinforcement fleets (Mission 5).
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

        // Collect ally, defense-pact ally, and buddy user IDs
        $allyIds = [];
        if ($botUser->alliance_id !== null) {
            $defensePactAllianceIds = resolve(BotCombatService::class)->getPactAllianceIds((int) $botUser->alliance_id, 'defense');
            $protectedAllianceIds = array_values(array_unique(array_merge([(int) $botUser->alliance_id], $defensePactAllianceIds)));
            $allyIds = User::whereIn('alliance_id', $protectedAllianceIds)
                ->where('id', '!=', $botUser->id)
                ->pluck('id')
                ->all();
        }

        $buddyIds = $this->buddyService->getBuddyUserIds($botUser->id);
        $protectedUserIds = array_values(array_unique(array_merge($allyIds, $buddyIds)));

        if (empty($protectedUserIds)) {
            return;
        }

        // Find planets belonging to allies/buddies
        $protectedPlanetIds = Planet::whereIn('user_id', $protectedUserIds)
            ->pluck('id')
            ->all();

        if (empty($protectedPlanetIds)) {
            return;
        }

        $now = Date::now()->timestamp;

        // Find active hostile attacks targeting those planets (mission 1 or 2)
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

            // Skip if the attacker is also an ally or buddy
            if (in_array($attack->user_id, $protectedUserIds, true) || $attack->user_id === $botUser->id) {
                continue;
            }

            // Skip if this bot already has an active ACS Defend mission toward this planet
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

            // Compute remaining time until impact to find a bot planet able to arrive in time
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
     * Attempts to dispatch an ACS Defend fleet from the best available bot planet.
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
                    // Send 75% of available combat ships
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

            // Compute flight duration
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

                // Fleet must arrive on or before impact
                if ($flightTime > $timeUntilImpact) {
                    continue;
                }

                // Launch ACS Defend mission with 1h hold duration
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
     * Manages automatic supply rockets for allied holding fleets
     * stationed on the bot's planets via the Alliance Depot.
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
                        // Refund deuterium on failure
                        $planet->addResources(new Resources(0, 0, $cost, 0));
                        $planet->save();
                    }
                }
            }
        }
    }

    /**
     * Records an error in the dedicated bots log channel.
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
