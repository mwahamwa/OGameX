<?php

namespace Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Services\ResearchQueueService;
use Tests\IsolatedAccountTestCase;

/**
 * Regression tests for Phase 13 Lot 2 (Scanner d'AI menu, queue ownership checks, ACS espionage).
 */
class Phase13Lot2Test extends IsolatedAccountTestCase
{
    public function testOrionMenuRendersScannerAiLabel(): void
    {
        $enResponse = $this->withSession(['locale' => 'en'])->get('/overview');
        $enResponse->assertStatus(200);
        $enResponse->assertSee('IA Scanner');

        $frResponse = $this->withSession(['locale' => 'fr'])->get('/overview');
        $frResponse->assertStatus(200);
        $frResponse->assertSee("Scanner d'AI");
    }

    public function testResearchQueueRejectsPlanetNotOwnedByPlayer(): void
    {
        $currentPlayer = $this->planetService->getPlayer();
        $this->assertNotNull($currentPlayer);

        $foreignPlanet = $this->createForeignPlanet();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Cannot add research on a planet not owned by this player.');

        resolve(ResearchQueueService::class)->add($currentPlayer, $foreignPlanet, 113);
    }

    public function testEspionageIncludesStationedAcsDefendFleetsInReport(): void
    {
        $this->playerSetResearchLevel('espionage_technology', 10);
        $this->planetAddUnit('espionage_probe', 10);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        $targetPlanet = $this->createForeignPlanet();
        $targetCoords = $targetPlanet->getPlanetCoordinates();

        $allyPlanet = $this->createForeignPlanet();
        $allyPlayer = $allyPlanet->getPlayer();
        $this->assertNotNull($allyPlayer);
        $allyCoords = $allyPlanet->getPlanetCoordinates();

        $nowTs = (int) Date::now()->timestamp;

        $acsDefendMission = new FleetMission();
        $acsDefendMission->user_id = $allyPlayer->getId();
        $acsDefendMission->planet_id_from = $allyPlanet->getPlanetId();
        $acsDefendMission->planet_id_to = $targetPlanet->getPlanetId();
        $acsDefendMission->galaxy_from = $allyCoords->galaxy;
        $acsDefendMission->system_from = $allyCoords->system;
        $acsDefendMission->position_from = $allyCoords->position;
        $acsDefendMission->type_from = PlanetType::Planet->value;
        $acsDefendMission->galaxy_to = $targetCoords->galaxy;
        $acsDefendMission->system_to = $targetCoords->system;
        $acsDefendMission->position_to = $targetCoords->position;
        $acsDefendMission->type_to = PlanetType::Planet->value;
        $acsDefendMission->mission_type = 5;
        $acsDefendMission->time_departure = $nowTs - 600;
        $acsDefendMission->time_holding = 86400;
        $acsDefendMission->time_arrival = $nowTs + 86300;
        $acsDefendMission->time_arrival_ms = ($nowTs + 86300) * 1000;
        $acsDefendMission->canceled = 0;
        $acsDefendMission->processed = 0;
        $acsDefendMission->cruiser = 7;
        $acsDefendMission->save();

        $this->get('/');

        $dispatchResponse = $this->post('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $targetCoords->galaxy,
            'system' => $targetCoords->system,
            'position' => $targetCoords->position,
            'type' => PlanetType::Planet->value,
            'mission' => 6,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            '_token' => csrf_token(),
            'holdingtime' => 0,
            'speed' => 10,
            'am210' => 10,
        ]);

        $dispatchResponse->assertStatus(200);
        $dispatchResponse->assertJson(['success' => true]);

        $espionageMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 6)
            ->latest('id')
            ->firstOrFail();

        $this->travelTo(Date::createFromTimestamp((int) $espionageMission->time_arrival + 2));
        $this->get('/overview')->assertStatus(200);

        $report = EspionageReport::where('planet_galaxy', $targetCoords->galaxy)
            ->where('planet_system', $targetCoords->system)
            ->where('planet_position', $targetCoords->position)
            ->latest('id')
            ->first();

        $this->assertNotNull($report);
        $this->assertIsArray($report->ships);
        $this->assertSame(7, $report->ships['cruiser'] ?? null);
    }
}
