<?php

declare(strict_types=1);

namespace Tests\Feature\FleetDispatch;

use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use Tests\FleetDispatchTestCase;

/**
 * High-precision concurrency and idempotence tests for fleet mission resolution.
 */
class FleetDispatchConcurrencyTest extends FleetDispatchTestCase
{
    protected int $missionType = 3;
    protected string $missionName = 'Transport';

    protected function basicSetup(): void
    {
        $this->planetSetObjectLevel('robot_factory', 2);
        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetSetObjectLevel('research_lab', 1);
        $this->playerSetResearchLevel('combustion_drive', 5);
        $this->planetAddUnit('small_cargo', 10);
        $this->planetAddResources(new Resources(100000, 100000, 100000, 0));
    }

    /**
     * Test that replaying updateMission on an already processed mission is completely idempotent.
     */
    public function testMissionResolutionIdempotenceUnderSimulatedReplay(): void
    {
        $this->basicSetup();

        $units = new UnitCollection();
        $units->addUnit(ObjectService::getUnitObjectByMachineName('small_cargo'), 2);
        $cargo = new Resources(1000, 500, 0, 0);

        // Send transport to own second planet
        $secondPlanet = $this->secondPlanetService;
        $this->assertNotNull($secondPlanet);
        $initialTargetMetal = $secondPlanet->metal()->get();
        $initialTargetCrystal = $secondPlanet->crystal()->get();

        $this->sendMissionToSecondPlanet($units, $cargo);

        // Advance time so the mission arrives
        $this->travel(2)->hours();

        $mission = FleetMission::where('mission_type', 3)
            ->where('parent_id', null)
            ->first();

        $this->assertNotNull($mission, 'Transport mission should exist.');
        $this->assertEquals(0, $mission->processed);

        $fleetMissionService = resolve(FleetMissionService::class);

        // First resolution: normal execution
        $fleetMissionService->updateMission($mission);

        $mission->refresh();
        $this->assertEquals(1, $mission->processed);

        // Verify return mission was spawned
        $returnMissionsCountFirst = FleetMission::where('parent_id', $mission->id)->count();
        $this->assertEquals(1, $returnMissionsCountFirst, 'Exactly 1 return mission should be created.');

        $secondPlanet->reloadPlanet();
        $afterFirstMetal = $secondPlanet->metal()->get();
        $afterFirstCrystal = $secondPlanet->crystal()->get();

        $this->assertGreaterThanOrEqual($initialTargetMetal + 1000, $afterFirstMetal);
        $this->assertGreaterThanOrEqual($initialTargetCrystal + 500, $afterFirstCrystal);

        // Second resolution (simulated duplicate queue job / scheduler race)
        $fleetMissionService->updateMission($mission);

        // Verify no duplicate return mission was spawned
        $returnMissionsCountSecond = FleetMission::where('parent_id', $mission->id)->count();
        $this->assertEquals(1, $returnMissionsCountSecond, 'Replay must NOT create duplicate return missions.');

        // Verify resources were not credited twice
        $secondPlanet->reloadPlanet();
        $afterSecondMetal = $secondPlanet->metal()->get();
        $afterSecondCrystal = $secondPlanet->crystal()->get();

        $this->assertEquals($afterFirstMetal, $afterSecondMetal, 'Replay must NOT credit resources twice.');
        $this->assertEquals($afterFirstCrystal, $afterSecondCrystal, 'Replay must NOT credit resources twice.');
    }
}
