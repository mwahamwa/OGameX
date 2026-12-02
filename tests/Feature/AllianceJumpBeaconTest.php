<?php

namespace Tests\Feature;

use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Planet\Coordinate;
use OGame\Services\AllianceJumpBeaconService;
use OGame\Services\AllianceService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

class AllianceJumpBeaconTest extends IsolatedAccountTestCase
{
    private function uniqueTag(string $prefix = 'JMP'): string
    {
        return $prefix . substr(md5(uniqid((string) mt_rand(), true)), 0, 4);
    }

    private function uniqueName(string $prefix = 'Jump Alliance'): string
    {
        return $prefix . ' ' . substr(md5(uniqid((string) mt_rand(), true)), 0, 6);
    }

    public function testDeployBeaconAndCalculateReduction(): void
    {
        $allianceService = resolve(AllianceService::class);
        $beaconService = resolve(AllianceJumpBeaconService::class);
        $fleetMissionService = resolve(FleetMissionService::class);

        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $player->planets->current();

        $alliance = $allianceService->createAlliance($this->currentUserId, $this->uniqueTag(), $this->uniqueName());

        // Baseline flight duration without beacon
        $player->getUser()->refresh();
        $targetCoordinate = new Coordinate($planet->getPlanetCoordinates()->galaxy, $planet->getPlanetCoordinates()->system + 5, 1);
        $units = new UnitCollection();
        $units->addUnit(ObjectService::getShipObjectByMachineName('small_cargo'), 5);

        $durationWithoutBeacon = $fleetMissionService->calculateFleetMissionDuration($planet, $targetCoordinate, $units);

        // Deploy Beacon
        $beacon = $beaconService->deployBeacon($planet, $alliance, 2);
        $this->assertEquals(2, $beacon->level);
        $this->assertTrue($beacon->is_active);
        $this->assertEquals(100, $beacon->range_systems);

        // Check coverage
        $isCovered = $beaconService->isCoordinateCoveredByAllianceBeacon($alliance->id, $planet->getPlanetCoordinates());
        $this->assertTrue($isCovered);

        // Duration with beacon should be shorter
        $durationWithBeacon = $fleetMissionService->calculateFleetMissionDuration($planet, $targetCoordinate, $units);
        $this->assertLessThan($durationWithoutBeacon, $durationWithBeacon);

        // Remove Beacon
        $beaconService->removeBeacon($planet);
        $this->assertNull($beaconService->getBeaconForPlanet($planet->getPlanetId()));
    }
}
