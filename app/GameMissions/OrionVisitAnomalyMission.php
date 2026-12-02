<?php

namespace OGame\GameMissions;

use Modules\ProjectOrion\Services\OrionAnomalyService;
use OGame\Enums\FleetMissionStatus;
use OGame\Enums\FleetSpeedType;
use OGame\GameMissions\Abstracts\GameMission;
use OGame\GameMissions\Models\MissionPossibleStatus;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Services\PlanetService;
use RuntimeException;

class OrionVisitAnomalyMission extends GameMission
{
    protected static string $name = 'Visiter anomalie';
    protected static int $typeId = 19;
    protected static bool $hasReturnMission = true;
    protected static FleetSpeedType $fleetSpeedType = FleetSpeedType::holding;
    protected static FleetMissionStatus $friendlyStatus = FleetMissionStatus::Friendly;

    public static function getName(): string
    {
        return __('projectorion::t_orion.mission_visit_anomaly');
    }

    /**
     * @inheritdoc
     */
    public function isMissionPossible(
        PlanetService $planet,
        Coordinate $targetCoordinate,
        PlanetType $targetType,
        UnitCollection $units
    ): MissionPossibleStatus {
        $parentCheck = parent::isMissionPossible($planet, $targetCoordinate, $targetType, $units);
        if (!$parentCheck->possible) {
            return $parentCheck;
        }

        $player = $planet->getPlayer();
        if ($player === null || !app()->bound(OrionAnomalyService::class)) {
            return new MissionPossibleStatus(false);
        }

        if ($targetType === PlanetType::DebrisField) {
            return new MissionPossibleStatus(false);
        }

        $anomaly = app(OrionAnomalyService::class)->getActiveAnomalyAtCoordinate(
            $targetCoordinate->galaxy,
            $targetCoordinate->system,
            $targetCoordinate->position,
            $player->getId()
        );

        if ($anomaly === null) {
            return new MissionPossibleStatus(false);
        }

        return new MissionPossibleStatus(true);
    }

    /**
     * @inheritdoc
     */
    protected function processArrival(FleetMission $mission): void
    {
        if (app()->bound(OrionAnomalyService::class)) {
            app(OrionAnomalyService::class)->processFleetVisitArrival($mission);
        }

        $this->startReturn(
            $mission,
            $this->fleetMissionService->getResources($mission),
            $this->fleetMissionService->getFleetUnits($mission)
        );

        $mission->processed = 1;
        $mission->save();
    }

    /**
     * @inheritdoc
     */
    protected function processReturn(FleetMission $mission): void
    {
        if ($mission->planet_id_to === null) {
            throw new RuntimeException('Orion anomaly return mission has no target planet.');
        }

        $destinationPlanet = $this->planetServiceFactory->make($mission->planet_id_to, true);
        if ($destinationPlanet === null) {
            throw new RuntimeException('Orion anomaly return target planet does not exist.');
        }

        $targetPlayer = $destinationPlanet->getPlayer();
        if ($targetPlayer === null) {
            throw new RuntimeException('Orion anomaly return target planet has no owner.');
        }

        $destinationPlanet->addUnits($this->fleetMissionService->getFleetUnits($mission));

        $returnResources = $this->fleetMissionService->getResources($mission);
        if ($returnResources->any()) {
            $destinationPlanet->addResources($returnResources);
        }

        $this->sendFleetReturnMessage($mission, $targetPlayer);

        $mission->processed = 1;
        $mission->save();
    }
}
