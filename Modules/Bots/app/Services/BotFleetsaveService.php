<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Throwable;

/**
 * Service managing contextual, emergency, and predictive night-time fleetsave for bots.
 */
class BotFleetsaveService
{
    /**
     * Per-turn memoized earliest active incoming hostile mission per planet ID.
     *
     * @var array<int, FleetMission|null>
     */
    private static array $incomingThreatByPlanetCache = [];

    /**
     * Clear in-memory incoming threat cache.
     */
    public static function clearCache(): void
    {
        self::$incomingThreatByPlanetCache = [];
    }

    /**
     * Batch-preload active incoming hostile missions for a set of planet IDs.
     *
     * @param array<int, int> $planetIds
     */
    public function preloadIncomingThreatsForPlanets(array $planetIds): void
    {
        $missingPlanetIds = [];
        foreach ($planetIds as $planetId) {
            if (!array_key_exists($planetId, self::$incomingThreatByPlanetCache)) {
                $missingPlanetIds[] = $planetId;
                self::$incomingThreatByPlanetCache[$planetId] = null;
            }
        }

        if ($missingPlanetIds === []) {
            return;
        }

        $missions = FleetMission::whereIn('planet_id_to', $missingPlanetIds)
            ->whereIn('mission_type', [1, 2, 9]) // Attack, ACS Attack, Moon Destruction
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('time_arrival', '>', time())
            ->orderBy('time_arrival', 'asc')
            ->get();

        foreach ($missions as $mission) {
            if ($mission->planet_id_to !== null && self::$incomingThreatByPlanetCache[$mission->planet_id_to] === null) {
                self::$incomingThreatByPlanetCache[$mission->planet_id_to] = $mission;
            }
        }
    }

    private BotFleetDispatchGuard $fleetDispatchGuard;

    public function __construct(
        private FleetMissionService $fleetMissionService,
        private ObjectService $objectService,
        BotFleetDispatchGuard|null $fleetDispatchGuard = null
    ) {
        $this->fleetDispatchGuard = $fleetDispatchGuard ?? resolve(BotFleetDispatchGuard::class);
    }

    /**
     * Evaluate and execute fleetsave for a planet if needed (emergency incoming attack or predictive night fleetsave).
     *
     * @param PlayerService $playerService
     * @param PlanetService $planetService
     * @param (callable(string): void)|null $logger
     * @return bool True if a fleetsave mission was successfully dispatched
     */
    public function processFleetsave(
        PlayerService $playerService,
        PlanetService $planetService,
        callable|null $logger = null
    ): bool {
        // Collect all flyable ships on this planet (exclude static/non-flyable units like solar satellite and crawler)
        $ships = new UnitCollection();
        $hasShips = false;
        foreach ($this->objectService->getShipObjects() as $ship) {
            if ($ship->machine_name === 'solar_satellite' || $ship->machine_name === 'crawler') {
                continue;
            }
            $amount = $planetService->getObjectAmount($ship->machine_name);
            if ($amount > 0) {
                $ships->addUnit($ship, $amount);
                $hasShips = true;
            }
        }

        if (!$hasShips || $ships->getAmount() === 0) {
            return false;
        }

        // 0. Check fleet slots
        if ($playerService->getFleetSlotsInUse() >= $playerService->getFleetSlotsMax()) {
            return false;
        }

        // 1. Check for incoming hostile attack specifically targeting this planet
        $incomingThreat = $this->getIncomingThreat($planetService);
        $isEmergency = ($incomingThreat !== null && $incomingThreat['seconds_until_impact'] <= 1800); // <= 30 mins

        // 2. Check for predictive night-time fleetsave
        $isNightTime = $this->isNightFleetsaveEligible($planetService, $ships);

        if (!$isEmergency && !$isNightTime) {
            return false;
        }

        $reason = $isEmergency ? 'EMERGENCY_INCOMING_ATTACK' : 'PREDICTIVE_NIGHT_FLEETSAVE';

        // Select the safest dispatchable target and mission type
        $candidates = [];
        $primaryDestination = $this->determineBestFleetsaveDestination($playerService, $planetService, $ships, $isEmergency);
        if ($primaryDestination !== null) {
            $candidates[] = $primaryDestination;
        }

        $fallbackSpeed = $isEmergency ? 10 : 3;
        foreach ($playerService->planets->allMoons() as $targetMoon) {
            if ($targetMoon->getPlanetId() !== $planetService->getPlanetId()) {
                $candidates[] = [
                    'coordinate' => $targetMoon->getPlanetCoordinates(),
                    'target_type' => PlanetType::Moon,
                    'mission_type' => 4,
                    'speed_percent' => $fallbackSpeed,
                    'holding_hours' => 0,
                ];
            }
        }
        foreach ($playerService->planets->allPlanets() as $targetColony) {
            if ($targetColony->getPlanetId() !== $planetService->getPlanetId()) {
                $candidates[] = [
                    'coordinate' => $targetColony->getPlanetCoordinates(),
                    'target_type' => $targetColony->getPlanetType(),
                    'mission_type' => 4,
                    'speed_percent' => $fallbackSpeed,
                    'holding_hours' => 0,
                ];
            }
        }
        if (
            $playerService->getResearchLevel('astrophysics') >= 1
            && $playerService->getExpeditionSlotsInUse() < $playerService->getExpeditionSlotsMax()
            && $ships->hasNonEspionageUnit()
        ) {
            $originCoords = $planetService->getPlanetCoordinates();
            $candidates[] = [
                'coordinate' => new Coordinate($originCoords->galaxy, $originCoords->system, 16),
                'target_type' => PlanetType::Planet,
                'mission_type' => 15,
                'speed_percent' => $fallbackSpeed,
                'holding_hours' => $isEmergency ? 1 : 2,
            ];
        }

        $destination = null;
        $resources = new Resources(0, 0, 0, 0);
        $totalCargo = (float) $ships->getTotalCargoCapacity($playerService);
        $currentDeut = (float) $planetService->deuterium()->get();

        foreach ($candidates as $candidate) {
            $guard = $this->fleetDispatchGuard->check(
                $planetService,
                $candidate['coordinate'],
                $candidate['target_type'],
                $candidate['mission_type'],
                $ships,
                null,
                (float) $candidate['speed_percent'],
                $candidate['holding_hours']
            );
            if (!$guard['ok']) {
                continue;
            }

            $availableDeut = max(0.0, $currentDeut - $guard['consumption']);
            // Load available resources up to cargo capacity, prioritizing deut > crystal > metal
            $loadedDeut = min($availableDeut, $totalCargo);
            $remainingCargo = max(0.0, $totalCargo - $loadedDeut);

            $loadedCrystal = min((float) $planetService->crystal()->get(), $remainingCargo);
            $remainingCargo = max(0.0, $remainingCargo - $loadedCrystal);

            $loadedMetal = min((float) $planetService->metal()->get(), $remainingCargo);

            $candidateResources = new Resources(
                (int) $loadedMetal,
                (int) $loadedCrystal,
                (int) $loadedDeut,
                0
            );

            if (!$this->fleetDispatchGuard->canDispatch(
                $planetService,
                $candidate['coordinate'],
                $candidate['target_type'],
                $candidate['mission_type'],
                $ships,
                $candidateResources,
                (float) $candidate['speed_percent'],
                $candidate['holding_hours']
            )) {
                continue;
            }

            $destination = $candidate;
            $resources = $candidateResources;
            break;
        }

        if ($destination === null) {
            return false;
        }

        try {
            retry(3, function () use ($planetService, $destination, $ships, $resources): void {
                $this->fleetMissionService->createNewFromPlanet(
                    planet: $planetService,
                    targetCoordinate: $destination['coordinate'],
                    targetType: $destination['target_type'],
                    missionType: $destination['mission_type'],
                    units: $ships,
                    resources: $resources,
                    speedPercent: $destination['speed_percent'],
                    holdingHours: $destination['holding_hours'],
                    parent_id: 0,
                    retreatAfterDefenderRetreat: false
                );
            });

            PlayerService::clearFleetSlotCache();

            if ($logger) {
                $coordStr = $destination['coordinate']->asString();
                $speedStr = ($destination['speed_percent'] * 10) . '%';
                $logger("   🛡️ [Fleetsave v2] ({$reason}) Déclenché depuis {$planetService->getPlanetName()} vers {$coordStr} (Type {$destination['mission_type']}, Vitesse: {$speedStr})");
            }

            $json = json_encode([
                'timestamp' => Date::now()->format('Y-m-d H:i:s'),
                'event' => 'BOT_ACTION_FLEETSAVE',
                'bot' => $playerService->getUsername(),
                'planet' => $planetService->getPlanetName(),
                'target' => $destination['coordinate']->asString(),
                'type' => $destination['mission_type'],
                'reason' => $reason,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                Log::channel('bots')->info($json);
            }

            if (!$isEmergency) {
                Cache::put("bot_night_fleetsave_planet_{$planetService->getPlanetId()}", true, 7200);
            }

            return true;
        } catch (Throwable $e) {
            $json = json_encode([
                'timestamp' => Date::now()->format('Y-m-d H:i:s'),
                'event' => 'FLEETSAVE_V2_DISPATCH_ERROR',
                'planet' => $planetService->getPlanetName(),
                'error' => $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                Log::channel('bots')->error($json);
            }
            return false;
        }
    }

    /**
     * Check if an incoming hostile fleet is targeting this specific planet.
     *
     * @param PlanetService $planetService
     * @return array{mission_id: int, seconds_until_impact: int}|null
     */
    public function getIncomingThreat(PlanetService $planetService): array|null
    {
        $planetId = $planetService->getPlanetId();
        if (array_key_exists($planetId, self::$incomingThreatByPlanetCache)) {
            $incomingMission = self::$incomingThreatByPlanetCache[$planetId];
        } else {
            $incomingMission = FleetMission::where('planet_id_to', $planetId)
                ->whereIn('mission_type', [1, 2, 9]) // Attack, ACS Attack, Moon Destruction
                ->where('processed', 0)
                ->where('canceled', 0)
                ->where('time_arrival', '>', time())
                ->orderBy('time_arrival', 'asc')
                ->first();
        }

        if (!$incomingMission) {
            return null;
        }

        $secondsLeft = max(0, $incomingMission->time_arrival - time());

        return [
            'mission_id' => $incomingMission->id,
            'seconds_until_impact' => $secondsLeft,
        ];
    }

    /**
     * Determine whether a planet currently has an active incoming hostile attack.
     */
    public function hasIncomingThreat(int $planetId): bool
    {
        if (array_key_exists($planetId, self::$incomingThreatByPlanetCache)) {
            return self::$incomingThreatByPlanetCache[$planetId] !== null;
        }

        return FleetMission::where('planet_id_to', $planetId)
            ->whereIn('mission_type', [1, 2, 9])
            ->where('processed', 0)
            ->where('canceled', 0)
            ->where('time_arrival', '>', time())
            ->exists();
    }

    /**
     * Check if predictive night fleetsave should activate.
     *
     * @param PlanetService $planetService
     * @param UnitCollection $ships
     * @return bool
     */
    public function isNightFleetsaveEligible(PlanetService $planetService, UnitCollection $ships): bool
    {
        $currentHour = (int) Date::now()->format('G'); // 0-23
        $isNightHour = ($currentHour >= 23 || $currentHour < 6);

        if (!$isNightHour) {
            return false;
        }

        // Prevent night fleetsave ping-pong every 5 minutes once a planet has fleetsaved
        if (Cache::has("bot_night_fleetsave_planet_{$planetService->getPlanetId()}")) {
            return false;
        }

        // Only fleetsave if ships are worth protecting (more than 5 ships or cargos present)
        $totalShips = $ships->getAmount();
        if ($totalShips < 5) {
            return false;
        }

        // Avoid triggering if fleetsave already in progress from this planet
        $activeOutboundFleetsave = FleetMission::where('planet_id_from', $planetService->getPlanetId())
            ->whereIn('mission_type', [4, 8, 15]) // Deploy, Recycle, Expedition
            ->where('processed', 0)
            ->where('canceled', 0)
            ->exists();

        return !$activeOutboundFleetsave;
    }

    /**
     * Determine best destination and mission parameters for fleetsave.
     *
     * @param PlayerService $playerService
     * @param PlanetService $planetService
     * @param UnitCollection $ships
     * @param bool $isEmergency
     * @return array{coordinate: Coordinate, target_type: PlanetType, mission_type: int, speed_percent: float, holding_hours: int}|null
     */
    public function determineBestFleetsaveDestination(
        PlayerService $playerService,
        PlanetService $planetService,
        UnitCollection $ships,
        bool $isEmergency
    ): array|null {
        $originCoords = $planetService->getPlanetCoordinates();
        $hasMoon = $planetService->isMoon();
        $speed = $isEmergency ? 10 : 3; // 10 = 100% emergency speed, 3 = 30% slow night speed

        // 1. Ghost Debris Fleetsave from Moon (100% Phalanx-proof)
        if ($hasMoon && $ships->getAmountByMachineName('recycler') > 0) {
            $debrisPos = ($originCoords->position > 1) ? ($originCoords->position - 1) : 2;
            return [
                'coordinate' => new Coordinate($originCoords->galaxy, $originCoords->system, $debrisPos),
                'target_type' => PlanetType::DebrisField,
                'mission_type' => 8, // Recycle
                'speed_percent' => $speed,
                'holding_hours' => 0,
            ];
        }

        // 1b. Moon-to-Moon Deploy (100% Phalanx-proof, cannot be scanned by enemy Phalanx)
        if ($hasMoon) {
            $allMoons = $playerService->planets->allMoons();
            foreach ($allMoons as $targetMoon) {
                if ($targetMoon->getPlanetId() !== $planetService->getPlanetId()) {
                    return [
                        'coordinate' => $targetMoon->getPlanetCoordinates(),
                        'target_type' => PlanetType::Moon,
                        'mission_type' => 4, // Deploy
                        'speed_percent' => $speed,
                        'holding_hours' => 0,
                    ];
                }
            }
        }

        // 2. Deploy to another personal colony
        $allPlanets = $playerService->planets->allPlanets();
        foreach ($allPlanets as $targetColony) {
            if ($targetColony->getPlanetId() !== $planetService->getPlanetId()) {
                return [
                    'coordinate' => $targetColony->getPlanetCoordinates(),
                    'target_type' => $targetColony->getPlanetType(),
                    'mission_type' => 4, // Deploy
                    'speed_percent' => $speed,
                    'holding_hours' => 0,
                ];
            }
        }

        // 3. Expedition to Position 16 as universal fallback (only if Astrophysics >= 1 and slot available)
        if (
            $playerService->getResearchLevel('astrophysics') >= 1
            && $playerService->getExpeditionSlotsInUse() < $playerService->getExpeditionSlotsMax()
            && $ships->hasNonEspionageUnit()
        ) {
            return [
                'coordinate' => new Coordinate($originCoords->galaxy, $originCoords->system, 16),
                'target_type' => PlanetType::Planet,
                'mission_type' => 15, // Expedition
                'speed_percent' => $speed,
                'holding_hours' => $isEmergency ? 1 : 2,
            ];
        }

        return null;
    }
}
