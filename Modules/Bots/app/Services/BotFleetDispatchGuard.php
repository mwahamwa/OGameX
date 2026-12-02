<?php

namespace Modules\Bots\Services;

use OGame\Factories\GameMissionFactory;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\PlanetService;

/**
 * Centralized pre-dispatch validation for all autonomous bot fleet missions.
 * Mirrors GameMission::start() & startMissionSanityChecks() so bots skip impossible
 * dispatches cleanly instead of throwing exceptions into bots.log.
 */
class BotFleetDispatchGuard
{
    public function __construct(
        private FleetMissionService $fleetMissionService,
    ) {
    }

    /**
     * Validate units, fleet slots, fuel tank capacity, cargo capacity, resources,
     * and mission-specific rules prior to createNewFromPlanet().
     *
     * @return array{ok: bool, consumption: int, reason: string, mission: GameMission|null}
     */
    public function check(
        PlanetService $planet,
        Coordinate $targetCoordinate,
        PlanetType $targetType,
        int $missionType,
        UnitCollection $units,
        Resources|null $resources = null,
        float $speedPercent = 10.0,
        int $holdingHours = 0,
    ): array {
        if ($units->getAmount() <= 0) {
            return ['ok' => false, 'consumption' => 0, 'reason' => 'empty_units', 'mission' => null];
        }

        $player = $planet->getPlayer();
        if ($player === null) {
            return ['ok' => false, 'consumption' => 0, 'reason' => 'no_owner', 'mission' => null];
        }

        if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
            return ['ok' => false, 'consumption' => 0, 'reason' => 'no_fleet_slots', 'mission' => null];
        }

        if (!$planet->hasUnits($units)) {
            return ['ok' => false, 'consumption' => 0, 'reason' => 'missing_units', 'mission' => null];
        }

        $mission = GameMissionFactory::getMissionById($missionType, [
            'fleetMissionService' => $this->fleetMissionService,
        ]);

        $consumption = $this->fleetMissionService->calculateConsumption(
            $planet,
            $units,
            $targetCoordinate,
            $holdingHours,
            $speedPercent,
            $mission
        );

        if ($units->getTotalFuelCapacity($player) < $consumption) {
            return ['ok' => false, 'consumption' => $consumption, 'reason' => 'insufficient_fuel_capacity', 'mission' => $mission];
        }

        $cargo = $resources ?? new Resources(0, 0, 0, 0);
        if ($cargo->sum() > $units->getTotalCargoCapacity($player)) {
            return ['ok' => false, 'consumption' => $consumption, 'reason' => 'exceeds_cargo_capacity', 'mission' => $mission];
        }

        $requiredResources = new Resources(
            $cargo->metal->get(),
            $cargo->crystal->get(),
            $cargo->deuterium->get() + $consumption,
            0
        );
        if (!$planet->hasResources($requiredResources)) {
            return ['ok' => false, 'consumption' => $consumption, 'reason' => 'insufficient_resources', 'mission' => $mission];
        }

        $status = $mission->isMissionPossible($planet, $targetCoordinate, $targetType, $units);
        if (!$status->possible) {
            return ['ok' => false, 'consumption' => $consumption, 'reason' => 'mission_impossible', 'mission' => $mission];
        }

        return ['ok' => true, 'consumption' => $consumption, 'reason' => 'ok', 'mission' => $mission];
    }

    public function canDispatch(
        PlanetService $planet,
        Coordinate $targetCoordinate,
        PlanetType $targetType,
        int $missionType,
        UnitCollection $units,
        Resources|null $resources = null,
        float $speedPercent = 10.0,
        int $holdingHours = 0,
    ): bool {
        return $this->check(
            $planet,
            $targetCoordinate,
            $targetType,
            $missionType,
            $units,
            $resources,
            $speedPercent,
            $holdingHours
        )['ok'];
    }
}
