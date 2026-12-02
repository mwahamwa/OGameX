<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use Tests\FleetDispatchTestCase;

/**
 * Test espionage report activity indicator (Issue #378).
 */
class EspionageActivityIndicatorTest extends FleetDispatchTestCase
{
    protected int $missionType = 6;
    protected string $missionName = 'Espionage';

    protected function basicSetup(): void
    {
        $this->planetAddUnit('espionage_probe', 10);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        // Set fleet speed to 1x so the mission doesn't arrive prematurely during dispatch
        $settingsService = resolve(\OGame\Services\SettingsService::class);
        $settingsService->set('economy_speed', 8);
        $settingsService->set('fleet_speed_war', 1);
        $settingsService->set('fleet_speed_holding', 1);
        $settingsService->set('fleet_speed_peaceful', 1);
    }

    /**
     * Test that espionage report accurately reflects target planet activity under 15 minutes.
     */
    public function testEspionageReportActivityUnder15Minutes(): void
    {
        $this->basicSetup();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);

        $foreignPlanet = $this->sendMissionToOtherPlayerPlanet($unitCollection, new Resources(0, 0, 0, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $mission = FleetMission::where('user_id', $player->getId())->latest('id')->firstOrFail();

        // Foreign planet updated at arrival time (0 minutes elapsed)
        $targetPlanetModel = $foreignPlanet->getPlanet();
        $targetPlanetModel->time_last_update = (int) $mission->time_arrival;
        $targetPlanetModel->save();

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 2));
        $this->get('/overview');

        $report = EspionageReport::where('planet_galaxy', $foreignPlanet->getPlanetCoordinates()->galaxy)
            ->where('planet_system', $foreignPlanet->getPlanetCoordinates()->system)
            ->where('planet_position', $foreignPlanet->getPlanetCoordinates()->position)
            ->latest('id')
            ->first();

        $this->assertNotNull($report);
        $this->assertLessThanOrEqual(1, $report->activity_minutes);

        $response = $this->get('/ajax/messages?tab=fleets&subtab=espionage');
        $response->assertStatus(200);
        $response->assertSee('&lt; 15 minutes ago', false);
    }

    /**
     * Test that espionage report reflects target planet activity between 15 and 60 minutes.
     */
    public function testEspionageReportActivityBetween15And60Minutes(): void
    {
        $this->basicSetup();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);

        $foreignPlanet = $this->sendMissionToOtherPlayerPlanet($unitCollection, new Resources(0, 0, 0, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $mission = FleetMission::where('user_id', $player->getId())->latest('id')->firstOrFail();

        // Target planet activity 35 minutes prior to arrival
        $targetPlanetModel = $foreignPlanet->getPlanet();
        $targetPlanetModel->time_last_update = (int) $mission->time_arrival - (35 * 60);
        $targetPlanetModel->save();
        $foreignPlanet->reloadPlanet();

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 2));
        $this->get('/overview');

        $report = EspionageReport::where('planet_galaxy', $foreignPlanet->getPlanetCoordinates()->galaxy)
            ->where('planet_system', $foreignPlanet->getPlanetCoordinates()->system)
            ->where('planet_position', $foreignPlanet->getPlanetCoordinates()->position)
            ->latest('id')
            ->first();

        $this->assertNotNull($report);
        $this->assertEquals(35, $report->activity_minutes);

        $response = $this->get('/ajax/messages?tab=fleets&subtab=espionage');
        $response->assertStatus(200);
        $response->assertSee('35 minutes ago', false);
    }

    /**
     * Test that espionage report reflects no activity beyond 60 minutes.
     */
    public function testEspionageReportActivityBeyond60Minutes(): void
    {
        $this->basicSetup();

        $unitCollection = new UnitCollection();
        $unitCollection->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);

        $foreignPlanet = $this->sendMissionToOtherPlayerPlanet($unitCollection, new Resources(0, 0, 0, 0));
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $mission = FleetMission::where('user_id', $player->getId())->latest('id')->firstOrFail();

        // Target planet activity 90 minutes prior to arrival
        $targetPlanetModel = $foreignPlanet->getPlanet();
        $targetPlanetModel->time_last_update = (int) $mission->time_arrival - (90 * 60);
        $targetPlanetModel->save();
        $foreignPlanet->reloadPlanet();

        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 2));
        $this->get('/overview');

        $report = EspionageReport::where('planet_galaxy', $foreignPlanet->getPlanetCoordinates()->galaxy)
            ->where('planet_system', $foreignPlanet->getPlanetCoordinates()->system)
            ->where('planet_position', $foreignPlanet->getPlanetCoordinates()->position)
            ->latest('id')
            ->first();

        $this->assertNotNull($report);
        $this->assertEquals(90, $report->activity_minutes);

        $response = $this->get('/ajax/messages?tab=fleets&subtab=espionage');
        $response->assertStatus(200);
        $response->assertSee('&gt; 60 minutes ago', false);
    }
}
