<?php

namespace Modules\ShipArchitect\Tests\Feature;

use Exception;
use Illuminate\Support\Facades\Date;
use Modules\ShipArchitect\Models\CustomShipBlueprint;
use Modules\ShipArchitect\Models\CustomShipQueue;
use Modules\ShipArchitect\Models\PlanetCustomShip;
use Modules\ShipArchitect\Services\CustomShipProductionService;
use Modules\ShipArchitect\Services\ShipArchitectService;
use OGame\Models\Resources;
use Tests\IsolatedAccountTestCase;

class ShipArchitectStudioTest extends IsolatedAccountTestCase
{
    public function test_user_can_access_ship_architect_index_and_designer(): void
    {
        $response = $this->get(route('shiparchitect.index'));
        $response->assertOk();
        $response->assertSee(__('shiparchitect::t_ship_architect.title'));

        $responseDesigner = $this->get(route('shiparchitect.designer'));
        $responseDesigner->assertOk();
        $responseDesigner->assertSee(__('shiparchitect::t_ship_architect.designer_title'));
    }

    public function test_ajax_calculate_returns_valid_stats(): void
    {
        $response = $this->postJson(route('shiparchitect.calculate-ajax'), [
            'base_chassis' => 'medium',
            'hull_module' => 'titanium',
            'weapon_module' => 'plasma',
            'engine_module' => 'impulse',
            'special_module' => 'fuel_injectors',
            'rapidfire_settings' => [
                'cruiser' => 5,
                'light_fighter' => 10,
            ],
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'stats' => [
                'cost_metal',
                'cost_crystal',
                'cost_deuterium',
                'structural_integrity',
                'attack',
                'shield',
                'speed',
                'capacity',
                'fuel_consumption',
                'engineering_cost',
                'surcharge_multiplier',
                'rf_targets_count',
            ],
        ]);
        $response->assertJson([
            'success' => true,
            'stats' => [
                'rf_targets_count' => 2,
            ],
        ]);
    }

    public function test_user_can_create_and_delete_blueprint(): void
    {
        $response = $this->post(route('shiparchitect.save'), [
            'name' => 'Intercepteur Nemesis-X',
            'base_chassis' => 'light',
            'hull_module' => 'aerodynamic',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [
                'espionage_probe' => 5,
            ],
        ]);

        $response->assertRedirect(route('shiparchitect.index'));

        $blueprint = CustomShipBlueprint::where('user_id', $this->currentUserId)
            ->where('name', 'Intercepteur Nemesis-X')
            ->first();

        $this->assertNotNull($blueprint);
        $this->assertSame('light', $blueprint->base_chassis);
        $this->assertIsArray($blueprint->rapidfire_settings);
        $this->assertSame(5, $blueprint->rapidfire_settings['espionage_probe'] ?? 0);

        // Delete the blueprint
        $deleteResponse = $this->post(route('shiparchitect.delete', ['id' => $blueprint->id]));
        $deleteResponse->assertRedirect(route('shiparchitect.index'));

        $this->assertDatabaseMissing('custom_ship_blueprints', ['id' => $blueprint->id]);
    }

    public function test_user_can_order_custom_ships_and_receive_them(): void
    {
        // 1. Create a blueprint
        $blueprint = CustomShipBlueprint::create([
            'user_id' => $this->currentUserId,
            'name' => 'Corvette Orion',
            'base_chassis' => 'light',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'cost_metal' => 2000,
            'cost_crystal' => 1000,
            'cost_deuterium' => 500,
            'structural_integrity' => 3000,
            'shield' => 20,
            'attack' => 60,
            'speed' => 12000,
            'capacity' => 50,
            'fuel_consumption' => 20,
        ]);

        // Give plenty of resources to current planet
        $planet = $this->planetService;
        $planet->addResources(new Resources(100000, 100000, 100000, 0));

        // 2. Order production of 5 units
        $orderResponse = $this->post(route('shiparchitect.order'), [
            'blueprint_id' => $blueprint->id,
            'amount' => 5,
        ]);

        $orderResponse->assertRedirect(route('shiparchitect.production'));

        $queue = CustomShipQueue::where('planet_id', $planet->getPlanetId())
            ->where('blueprint_id', $blueprint->id)
            ->first();

        $this->assertNotNull($queue);
        $this->assertSame(5, $queue->amount);
        $this->assertFalse($queue->processed);

        // 3. Fast forward time past time_end
        $this->travelTo(Date::createFromTimestamp($queue->time_end + 5));

        // 4. Process queue via service
        $productionService = app(CustomShipProductionService::class);
        $productionService->processPlanetQueue($planet);

        $queue->refresh();
        $this->assertTrue($queue->processed);

        // Verify ships are in planet inventory
        $customShip = PlanetCustomShip::where('planet_id', $planet->getPlanetId())
            ->where('blueprint_id', $blueprint->id)
            ->first();

        $this->assertNotNull($customShip);
        $this->assertSame(5, $customShip->amount);
    }

    public function test_custom_ship_can_be_dispatched_on_fleet_mission(): void
    {
        $blueprint = CustomShipBlueprint::create([
            'user_id' => $this->currentUserId,
            'name' => 'Corvette Spectre',
            'base_chassis' => 'light',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
            'cost_metal' => 3000,
            'cost_crystal' => 1000,
            'cost_deuterium' => 0,
            'cost_energy' => 0,
            'structural_integrity' => 4000,
            'shield' => 10,
            'attack' => 50,
            'speed' => 12500,
            'capacity' => 100,
            'fuel_consumption' => 20,
        ]);

        $planet = $this->planetService;
        $player = $planet->getPlayer();
        $this->assertNotNull($player);
        $planet->addResources(new Resources(100000, 100000, 100000, 0));

        PlanetCustomShip::create([
            'planet_id' => $planet->getPlanetId(),
            'blueprint_id' => $blueprint->id,
            'amount' => 10,
        ]);

        $syntheticId = 10000 + $blueprint->id;

        // 1. check-target with custom ship
        $checkResponse = $this->postJson('/ajax/fleet/dispatch/check-target', [
            'galaxy' => $planet->getPlanetCoordinates()->galaxy,
            'system' => $planet->getPlanetCoordinates()->system,
            'position' => 16,
            'type' => 1,
            'am' . $syntheticId => 2,
        ]);

        $checkResponse->assertOk();
        $checkResponse->assertJson(['status' => 'success']);

        // 2. dispatch send-fleet (Expedition mission type 15)
        $player->setResearchLevel('astrophysics', 1);

        $sendResponse = $this->postJson('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $planet->getPlanetCoordinates()->galaxy,
            'system' => $planet->getPlanetCoordinates()->system,
            'position' => 16,
            'type' => 1,
            'mission' => 15,
            'speed' => 10,
            'holdingtime' => 1,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'am' . $syntheticId => 2,
        ]);

        $sendResponse->assertOk();
        $sendResponse->assertJson(['success' => true]);

        // Verify custom ships were deducted from planet
        $remaining = PlanetCustomShip::where('planet_id', $planet->getPlanetId())
            ->where('blueprint_id', $blueprint->id)
            ->value('amount');

        $this->assertSame(8, $remaining);
    }

    public function test_custom_ships_arrive_and_persist_on_destination_planet(): void
    {
        $blueprint = CustomShipBlueprint::create([
            'user_id' => $this->currentUserId,
            'name' => 'Transport Prototype',
            'base_chassis' => 'light',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
            'cost_metal' => 3000,
            'cost_crystal' => 1000,
            'cost_deuterium' => 0,
            'cost_energy' => 0,
            'structural_integrity' => 4000,
            'shield' => 10,
            'attack' => 50,
            'speed' => 12500,
            'capacity' => 5000,
            'fuel_consumption' => 20,
        ]);

        $planet1 = $this->planetService;
        $player = $planet1->getPlayer();
        $this->assertNotNull($player);
        $planet1->addResources(new Resources(100000, 100000, 100000, 0));

        $secondPlanetService = $this->secondPlanetService;
        $this->assertNotNull($secondPlanetService);

        PlanetCustomShip::create([
            'planet_id' => $planet1->getPlanetId(),
            'blueprint_id' => $blueprint->id,
            'amount' => 5,
        ]);

        $syntheticId = 10000 + $blueprint->id;

        // Deploy to second planet
        $sendResponse = $this->postJson('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $secondPlanetService->getPlanetCoordinates()->galaxy,
            'system' => $secondPlanetService->getPlanetCoordinates()->system,
            'position' => $secondPlanetService->getPlanetCoordinates()->position,
            'type' => 1,
            'mission' => 4, // Deploy
            'speed' => 10,
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
            'am' . $syntheticId => 5,
        ]);

        $sendResponse->assertOk();
        $sendResponse->assertJson(['success' => true]);

        // Advance time to mission arrival
        $this->travelTo(Date::now()->addHour());

        // Update fleet missions
        $this->get('/ajax/fleet/eventbox/fetch')->assertOk();

        // Check that destination planet has the 5 custom ships persisted
        $destAmount = PlanetCustomShip::where('planet_id', $secondPlanetService->getPlanetId())
            ->where('blueprint_id', $blueprint->id)
            ->value('amount');

        $this->assertSame(5, $destAmount);
    }

    public function test_custom_ships_transport_mission_returns_safely_to_origin(): void
    {
        $blueprint = CustomShipBlueprint::create([
            'user_id' => $this->currentUserId,
            'name' => 'Cargo Runner',
            'base_chassis' => 'light',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
            'cost_metal' => 3000,
            'cost_crystal' => 1000,
            'cost_deuterium' => 0,
            'cost_energy' => 0,
            'structural_integrity' => 4000,
            'shield' => 10,
            'attack' => 50,
            'speed' => 12500,
            'capacity' => 5000,
            'fuel_consumption' => 20,
        ]);

        $planet1 = $this->planetService;
        $player = $planet1->getPlayer();
        $this->assertNotNull($player);
        $planet1->addResources(new Resources(100000, 100000, 100000, 0));

        $secondPlanetService = $this->secondPlanetService;
        $this->assertNotNull($secondPlanetService);

        PlanetCustomShip::create([
            'planet_id' => $planet1->getPlanetId(),
            'blueprint_id' => $blueprint->id,
            'amount' => 5,
        ]);

        $syntheticId = 10000 + $blueprint->id;

        // Send transport mission (type 3)
        $sendResponse = $this->postJson('/ajax/fleet/dispatch/send-fleet', [
            'galaxy' => $secondPlanetService->getPlanetCoordinates()->galaxy,
            'system' => $secondPlanetService->getPlanetCoordinates()->system,
            'position' => $secondPlanetService->getPlanetCoordinates()->position,
            'type' => 1,
            'mission' => 3, // Transport
            'speed' => 10,
            'metal' => 100,
            'crystal' => 100,
            'deuterium' => 0,
            'am' . $syntheticId => 5,
        ]);

        $sendResponse->assertOk();
        $sendResponse->assertJson(['success' => true]);

        // Advance time to mission arrival at destination (should trigger startReturn without error)
        $this->travelTo(Date::now()->addHour());
        $this->get('/ajax/fleet/eventbox/fetch')->assertOk();

        // Advance time to return arrival at origin planet
        $this->travelTo(Date::now()->addHours(2));
        $this->get('/ajax/fleet/eventbox/fetch')->assertOk();

        // Check origin planet has all 5 custom ships back
        $originAmount = PlanetCustomShip::where('planet_id', $planet1->getPlanetId())
            ->where('blueprint_id', $blueprint->id)
            ->value('amount');

        $this->assertSame(5, $originAmount);
    }

    public function test_blueprint_specs_cannot_be_retro_edited_when_ships_exist_and_queue_processing_is_idempotent(): void
    {
        $blueprint = CustomShipBlueprint::create([
            'user_id' => $this->currentUserId,
            'name' => 'Frigate LockTest',
            'base_chassis' => 'light',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
            'cost_metal' => 2000,
            'cost_crystal' => 1000,
            'cost_deuterium' => 500,
            'structural_integrity' => 3000,
            'shield' => 20,
            'attack' => 60,
            'speed' => 12000,
            'capacity' => 50,
            'fuel_consumption' => 20,
        ]);

        $planet = $this->planetService;
        $planet->addResources(new Resources(100000, 100000, 100000, 0));

        $productionService = app(CustomShipProductionService::class);
        $queue = $productionService->addProductionOrder($planet, $blueprint->id, 3);

        // Processing completed queue twice must only credit 3 ships once
        $this->travelTo(Date::createFromTimestamp($queue->time_end + 10));
        $productionService->processPlanetQueue($planet);
        $productionService->processPlanetQueue($planet);

        $amount = PlanetCustomShip::where('planet_id', $planet->getPlanetId())
            ->where('blueprint_id', $blueprint->id)
            ->value('amount');
        $this->assertSame(3, $amount);

        // Retro-editing specs of a blueprint with existing ships must be rejected
        $architectService = app(ShipArchitectService::class);
        $user = $planet->getPlayer()?->getUser();
        $this->assertNotNull($user);

        $this->expectException(Exception::class);
        $architectService->saveBlueprint($user, [
            'blueprint_id' => $blueprint->id,
            'name' => 'Frigate LockTest',
            'base_chassis' => 'light',
            'hull_module' => 'aerodynamic',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
        ]);
    }
}
