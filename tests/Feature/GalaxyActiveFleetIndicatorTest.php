<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Resources;
use OGame\Services\DebrisFieldService;
use Tests\IsolatedAccountTestCase;

/**
 * Test galaxy view active fleet indicators (Issue #359).
 */
class GalaxyActiveFleetIndicatorTest extends IsolatedAccountTestCase
{
    /**
     * Test that active attack fleet shows fleetHostile icon and tooltip in galaxy view.
     */
    public function testGalaxyShowsHostileFleetIndicator(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        // Create an active outbound attack mission to target position
        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinates->galaxy;
        $mission->system_from = $coordinates->system;
        $mission->position_from = $coordinates->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 1; // Attack
        $now = (int) Date::now()->timestamp;
        $mission->time_departure = $now;
        $mission->time_arrival = $now + 3600;
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->metal = 0;
        $mission->crystal = 0;
        $mission->deuterium = 0;
        $mission->save();

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $galaxyContent = $response->json('system.galaxyContent');
        $this->assertIsArray($galaxyContent);

        $rowFound = false;
        foreach ($galaxyContent as $row) {
            if ($row['position'] === $coordinates->position && !empty($row['planets'])) {
                foreach ($row['planets'] as $planetObj) {
                    if ($planetObj['planetType'] === 1) {
                        $this->assertNotEmpty($planetObj['fleet']);
                        $this->assertEquals('fleetHostile', $planetObj['fleet'][0]['class']);
                        $this->assertEquals(__('t_ingame.galaxy.fleet_attacking'), $planetObj['fleet'][0]['text']);
                        $rowFound = true;
                    }
                }
            }
        }
        $this->assertTrue($rowFound, 'Hostile fleet indicator was not found on target planet row');
    }

    /**
     * Test that active espionage fleet shows fleetNeutral icon and tooltip in galaxy view.
     */
    public function testGalaxyShowsEspionageFleetIndicator(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinates->galaxy;
        $mission->system_from = $coordinates->system;
        $mission->position_from = $coordinates->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 6; // Espionage
        $now = (int) Date::now()->timestamp;
        $mission->time_departure = $now;
        $mission->time_arrival = $now + 3600;
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->metal = 0;
        $mission->crystal = 0;
        $mission->deuterium = 0;
        $mission->save();

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $galaxyContent = $response->json('system.galaxyContent');

        $rowFound = false;
        foreach ($galaxyContent as $row) {
            if ($row['position'] === $coordinates->position && !empty($row['planets'])) {
                foreach ($row['planets'] as $planetObj) {
                    if ($planetObj['planetType'] === 1) {
                        $this->assertNotEmpty($planetObj['fleet']);
                        $this->assertEquals('fleetNeutral', $planetObj['fleet'][0]['class']);
                        $this->assertEquals(__('t_ingame.galaxy.fleet_spying'), $planetObj['fleet'][0]['text']);
                        $rowFound = true;
                    }
                }
            }
        }
        $this->assertTrue($rowFound, 'Espionage fleet indicator was not found on target planet row');
    }

    /**
     * Test that active transport fleet shows fleetNormal icon and tooltip in galaxy view.
     */
    public function testGalaxyShowsPeacefulFleetIndicator(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinates->galaxy;
        $mission->system_from = $coordinates->system;
        $mission->position_from = $coordinates->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
        $mission->type_to = PlanetType::Planet->value;
        $mission->mission_type = 3; // Transport
        $now = (int) Date::now()->timestamp;
        $mission->time_departure = $now;
        $mission->time_arrival = $now + 3600;
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->metal = 0;
        $mission->crystal = 0;
        $mission->deuterium = 0;
        $mission->save();

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $galaxyContent = $response->json('system.galaxyContent');

        $rowFound = false;
        foreach ($galaxyContent as $row) {
            if ($row['position'] === $coordinates->position && !empty($row['planets'])) {
                foreach ($row['planets'] as $planetObj) {
                    if ($planetObj['planetType'] === 1) {
                        $this->assertNotEmpty($planetObj['fleet']);
                        $this->assertEquals('fleetNormal', $planetObj['fleet'][0]['class']);
                        $this->assertEquals(__('t_ingame.galaxy.fleet_underway'), $planetObj['fleet'][0]['text']);
                        $rowFound = true;
                    }
                }
            }
        }
        $this->assertTrue($rowFound, 'Peaceful fleet indicator was not found on target planet row');
    }

    /**
     * Test that active harvest fleet shows on debris field in galaxy view.
     */
    public function testGalaxyShowsHarvestFleetIndicatorOnDebrisField(): void
    {
        $coordinates = $this->planetService->getPlanetCoordinates();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        // Add debris field
        $debrisField = resolve(DebrisFieldService::class);
        $debrisField->loadOrCreateForCoordinates($coordinates);
        $debrisField->appendResources(new Resources(1000, 1000, 0, 0));
        $debrisField->save();

        // Create harvest mission
        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinates->galaxy;
        $mission->system_from = $coordinates->system;
        $mission->position_from = $coordinates->position;
        $mission->type_from = PlanetType::Planet->value;
        $mission->galaxy_to = $coordinates->galaxy;
        $mission->system_to = $coordinates->system;
        $mission->position_to = $coordinates->position;
        $mission->type_to = PlanetType::DebrisField->value;
        $mission->mission_type = 8; // Recycle
        $now = (int) Date::now()->timestamp;
        $mission->time_departure = $now;
        $mission->time_arrival = $now + 3600;
        $mission->processed = 0;
        $mission->canceled = 0;
        $mission->metal = 0;
        $mission->crystal = 0;
        $mission->deuterium = 0;
        $mission->save();

        $this->get('/');

        $response = $this->post('ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coordinates->galaxy,
            'system' => $coordinates->system,
        ]);

        $response->assertOk();
        $galaxyContent = $response->json('system.galaxyContent');

        $debrisFound = false;
        foreach ($galaxyContent as $row) {
            if ($row['position'] === $coordinates->position && !empty($row['planets'])) {
                foreach ($row['planets'] as $planetObj) {
                    if ($planetObj['planetType'] === 2) {
                        $this->assertNotEmpty($planetObj['fleet']);
                        $this->assertEquals('fleetNormal', $planetObj['fleet'][0]['class']);
                        $this->assertEquals(__('t_ingame.galaxy.fleet_underway'), $planetObj['fleet'][0]['text']);
                        $debrisFound = true;
                    }
                }
            }
        }
        $this->assertTrue($debrisFound, 'Harvest fleet indicator was not found on debris field');
    }
}
