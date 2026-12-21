<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Log;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Throwable;

class BotColonizationService
{
    private BotFleetDispatchGuard $fleetDispatchGuard;

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private SettingsService $settingsService,
        private UnitQueueService $unitQueueService,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null,
    ) {
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
    }

    /**
     * Process colonization check and execution for a bot player.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param callable|null $logger
     * @return void
     */
    public function processColonization(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        try {
            $currentPlanetCount = $player->planets->planetCount();
            $maxPlanets = $player->getMaxPlanetAmount();

            if ($currentPlanetCount >= $maxPlanets) {
                return;
            }

            // Check if there is already a colonisation mission in flight
            $hasInFlightMission = FleetMission::where('user_id', $player->getId())
                ->where('mission_type', 7) // Colonisation
                ->where('processed', 0)
                ->where('canceled', 0)
                ->exists();

            if ($hasInFlightMission) {
                return;
            }

            // Check fleet slots
            $freeSlots = $player->getFleetSlotsMax() - $player->getFleetSlotsInUse();
            if ($freeSlots <= 0) {
                return;
            }

            $homeworld = $player->planets->current();
            $candidateCoords = $this->findBestAvailableCoordinate($player, $homeworld, $profile);

            if ($candidateCoords === null) {
                return;
            }

            // Check if any of player's planets has a colony ship
            $planetWithColonyShip = null;
            foreach ($player->planets->allPlanets() as $planet) {
                $planet->reloadPlanet();
                if ($planet->getObjectAmount('colony_ship') > 0) {
                    $planetWithColonyShip = $planet;
                    break;
                }
            }

            if ($planetWithColonyShip !== null) {
                // Launch colonization mission
                $this->launchColonizationMission($player, $planetWithColonyShip, $candidateCoords, $logger);
            } else {
                // Try to build a colony ship on a suitable planet
                $this->tryBuildColonyShip($player, $logger);
            }
        } catch (Throwable $e) {
            $this->logJson('BOT_COLONIZATION_ERROR', [
                'bot_id' => $player->getId(),
                'profile' => $profile,
            ], $e);
        }
    }

    /**
     * Find best available slot in nearby systems.
     *
     * @param PlayerService $player
     * @param PlanetService $originPlanet
     * @param string $profile
     * @param int $systemRange
     * @return Coordinate|null
     */
    public function findBestAvailableCoordinate(
        PlayerService $player,
        PlanetService $originPlanet,
        string $profile,
        int $systemRange = 25,
        int $maxPerSystem = 2,
    ): Coordinate|null {
        $originCoords = $originPlanet->getPlanetCoordinates();
        $galaxy = $originCoords->galaxy;

        $preferredPositions = match ($profile) {
            'SCIENTIFIQUE' => [8, 7, 9, 6, 10, 1, 2, 3, 13, 14, 15, 5, 11, 4, 12],
            default => [8, 7, 9, 6, 10, 5, 11, 4, 12, 13, 14, 15, 1, 2, 3],
        };

        $totalSystems = $this->settingsService->numberOfSystems();

        // Count how many planets (existing + in-flight colonizations) this player already has per system
        // so new colonies spread naturally across neighboring systems instead of stacking 14 in one system.
        $ownPerSystem = Planet::where('user_id', $player->getId())
            ->where('galaxy', $galaxy)
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->selectRaw('`system`, count(*) as c')
            ->groupBy('system')
            ->pluck('c', 'system')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();

        $ownInFlight = FleetMission::where('user_id', $player->getId())
            ->where('galaxy_to', $galaxy)
            ->where('mission_type', 7)
            ->where('processed', 0)
            ->where('canceled', 0)
            ->pluck('system_to')
            ->all();
        foreach ($ownInFlight as $inFlightSys) {
            $s = (int) $inFlightSys;
            $ownPerSystem[$s] = ($ownPerSystem[$s] ?? 0) + 1;
        }

        // First pass: respect $maxPerSystem spread cap. Second pass fallback: uncapped so colonization never deadlocks.
        foreach ([$maxPerSystem, PHP_INT_MAX] as $cap) {
            for ($offset = 0; $offset <= $systemRange; $offset++) {
                $systemsToCheck = $offset === 0 ? [$originCoords->system] : [
                    $originCoords->system + $offset,
                    $originCoords->system - $offset,
                ];

                foreach ($systemsToCheck as $sys) {
                    if ($sys < 1 || $sys > $totalSystems) {
                        continue;
                    }
                    if (($ownPerSystem[$sys] ?? 0) >= $cap) {
                        continue;
                    }

                    // Get all existing planets in this system
                    $occupiedPositions = Planet::where('galaxy', $galaxy)
                        ->where('system', $sys)
                        ->where('planet_type', PlanetType::Planet->value)
                        ->where('destroyed', 0)
                        ->pluck('planet')
                        ->toArray();

                    // Get positions targeted by active colonization missions
                    $targetedPositions = FleetMission::where('galaxy_to', $galaxy)
                        ->where('system_to', $sys)
                        ->where('mission_type', 7)
                        ->where('processed', 0)
                        ->where('canceled', 0)
                        ->pluck('position_to')
                        ->toArray();

                    $unavailable = array_merge($occupiedPositions, $targetedPositions);

                    foreach ($preferredPositions as $pos) {
                        if (in_array($pos, $unavailable)) {
                            continue;
                        }

                        if (!$player->canColonizePosition($pos)) {
                            continue;
                        }

                        return new Coordinate($galaxy, $sys, $pos);
                    }
                }
            }
        }

        return null;
    }

    /**
     * Launch a colonization mission from origin planet to target coordinate.
     *
     * @param PlayerService $player
     * @param PlanetService $originPlanet
     * @param Coordinate $targetCoordinate
     * @param callable|null $logger
     * @return void
     */
    public function launchColonizationMission(
        PlayerService $player,
        PlanetService $originPlanet,
        Coordinate $targetCoordinate,
        callable|null $logger = null
    ): void {
        $units = new UnitCollection();
        $colonyShipObj = ObjectService::getUnitObjectByMachineName('colony_ship');
        $units->addUnit($colonyShipObj, 1);

        // Add small escort or cargo if available for initial colony setup
        if ($originPlanet->getObjectAmount('small_cargo') >= 2) {
            $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 2);
        }

        // Small initial resources to kickstart colony (capped to fit within fleet cargo capacity)
        $totalCargoCapacity = $units->getTotalCargoCapacity($player);
        $maxResourcePart = (int) floor($totalCargoCapacity / 3);
        $metalCargo = min($maxResourcePart, (int) floor($originPlanet->metal()->get() * 0.1));
        $crystalCargo = min($maxResourcePart, (int) floor($originPlanet->crystal()->get() * 0.1));
        $resources = new Resources($metalCargo, $crystalCargo, 0, 0);

        if (!$this->fleetDispatchGuard->canDispatch($originPlanet, $targetCoordinate, PlanetType::Planet, 7, $units, $resources, 10.0, 0)) {
            $resources = new Resources(0, 0, 0, 0);
            if (!$this->fleetDispatchGuard->canDispatch($originPlanet, $targetCoordinate, PlanetType::Planet, 7, $units, $resources, 10.0, 0)) {
                return;
            }
        }

        $this->fleetMissionService->createNewFromPlanet(
            planet: $originPlanet,
            targetCoordinate: $targetCoordinate,
            targetType: PlanetType::Planet,
            missionType: 7, // Colonisation
            units: $units,
            resources: $resources,
            speedPercent: 10.0,
            holdingHours: 0,
            parent_id: 0,
            retreatAfterDefenderRetreat: false
        );

        PlayerService::clearFleetSlotCache();

        if ($logger) {
            $logger("   🚀 [Colonisation] Mission de colonisation lancée depuis {$originPlanet->getPlanetName()} vers [{$targetCoordinate->asString()}]");
        }
    }

    /**
     * Try to queue construction of a colony ship on the best planet.
     *
     * @param PlayerService $player
     * @param callable|null $logger
     * @return void
     */
    private function tryBuildColonyShip(PlayerService $player, callable|null $logger = null): void
    {
        $colonyShipObj = ObjectService::getObjectByMachineName('colony_ship');

        foreach ($player->planets->allPlanets() as $planet) {
            $planet->reloadPlanet();
            if (!ObjectService::objectRequirementsMet('colony_ship', $planet)) {
                continue;
            }

            $price = ObjectService::getObjectPrice('colony_ship', $planet);
            if ($planet->hasResources($price)) {
                $this->unitQueueService->add($planet, $colonyShipObj->id, 1);
                if ($logger) {
                    $logger("   🛠️ [Colonisation] Production d'un Vaisseau de colonisation lancée sur {$planet->getPlanetName()}");
                }
                break;
            }
        }
    }

    /**
     * Log helper.
     *
     * @param string $eventType
     * @param array<string, mixed> $data
     * @param Throwable|null $exception
     * @return void
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $logEntry = array_merge([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
        ], $data);

        if ($exception !== null) {
            $logEntry['exception'] = [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
            ];
        }

        $json = json_encode($logEntry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}
