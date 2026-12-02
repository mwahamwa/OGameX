<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Modules\Bots\Services\BotTurnService;
use Modules\GalacticEvents\Models\GalaxyAnomaly;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for Galaxy Anomalies & Dynamic Space Events.
 */
class GalaxyAnomalyTest extends IsolatedAccountTestCase
{
    protected function tearDown(): void
    {
        Cache::lock('bot_run_execution_lock', 60)->forceRelease();
        Cache::lock("bot_turn_{$this->currentUserId}", 120)->forceRelease();

        parent::tearDown();
    }

    /**
     * Test anomaly spawning and cleanup of expired anomalies.
     */
    public function test_anomaly_spawning_and_cleanup(): void
    {
        $service = resolve(GalaxyAnomalyService::class);

        // Spawn 3 anomalies
        $spawned = $service->spawnRandomAnomalies(3);
        $this->assertCount(3, $spawned);

        $anomaly = $spawned[0];
        $this->assertEquals(16, $anomaly->position);
        $this->assertContains($anomaly->type, [
            GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE,
            GalaxyAnomaly::TYPE_SOLAR_FLARE,
            GalaxyAnomaly::TYPE_ION_STORM,
            GalaxyAnomaly::TYPE_GRAVITATIONAL_RIFT,
        ]);
        $this->assertGreaterThanOrEqual(10, $anomaly->intensity);
        $this->assertLessThanOrEqual(100, $anomaly->intensity);
        $this->assertTrue($anomaly->isActiveAndAvailable());

        // Create an anomaly that expired more than 24h ago
        $expiredAnomaly = GalaxyAnomaly::create([
            'galaxy' => 1,
            'system' => 499,
            'position' => 16,
            'type' => GalaxyAnomaly::TYPE_ION_STORM,
            'intensity' => 50,
            'is_depleted' => false,
            'starts_at' => Date::now()->subHours(30),
            'expires_at' => Date::now()->subHours(25),
        ]);

        $cleanedCount = $service->cleanupExpiredAnomalies();
        $this->assertGreaterThanOrEqual(1, $cleanedCount);
        $this->assertNull(GalaxyAnomaly::find($expiredAnomaly->id));
    }

    /**
     * Test solar flare anomaly boosts solar satellite energy production by +50%.
     */
    public function test_solar_flare_energy_multiplier(): void
    {
        $service = resolve(GalaxyAnomalyService::class);
        $coords = $this->planetService->getPlanetCoordinates();

        // Baseline multiplier without anomaly
        $baselineMultiplier = $service->getSystemEnergyMultiplier($coords->galaxy, $coords->system);
        $this->assertEquals(1.0, $baselineMultiplier);

        // Add solar satellites to planet
        $this->planetAddUnit('solar_satellite', 10);
        $prodBefore = $this->planetService->getObjectProduction('solar_satellite')->energy->get();
        $this->assertGreaterThan(0, $prodBefore);

        // Create active solar flare anomaly in the same system
        GalaxyAnomaly::create([
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 16,
            'type' => GalaxyAnomaly::TYPE_SOLAR_FLARE,
            'intensity' => 50,
            'is_depleted' => false,
            'starts_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHours(2),
        ]);

        $boostedMultiplier = $service->getSystemEnergyMultiplier($coords->galaxy, $coords->system);
        $this->assertEquals(1.5, $boostedMultiplier);

        // Check that calculated solar satellite production is boosted by 1.5x
        $prodAfter = $this->planetService->getObjectProduction('solar_satellite')->energy->get();
        $this->assertEquals((int) round($prodBefore * 1.5), $prodAfter);
    }

    /**
     * Test expedition resolving an Ancient Wreckage anomaly.
     */
    public function test_expedition_resolves_ancient_wreckage_anomaly(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();

        // Prepare requirements: large cargos, probe, fuel, astrophysics & computer tech
        $this->planetAddResources(new Resources(10000, 10000, 100000, 0));
        $this->planetAddUnit('large_cargo', 10);
        $this->planetAddUnit('espionage_probe', 2);
        $this->playerSetResearchLevel('astrophysics', 1);
        $this->playerSetResearchLevel('computer_technology', 5);

        // Create an Ancient Wreckage anomaly at position 16 in current system (valid for 24 hours)
        $anomaly = GalaxyAnomaly::create([
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 16,
            'type' => GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE,
            'intensity' => 80,
            'is_depleted' => false,
            'starts_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHours(24),
        ]);

        // Launch expedition mission (15) to position 16
        /** @var FleetMissionService $fleetMissionService */
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->planetService->getPlayer()]);
        $units = new UnitCollection();
        $units->addUnit(resolve(ObjectService::class)->getUnitObjectByMachineName('large_cargo'), 5);

        $targetCoordinate = new Coordinate($coords->galaxy, $coords->system, 16);
        $mission = $fleetMissionService->createNewFromPlanet(
            planet: $this->planetService,
            targetCoordinate: $targetCoordinate,
            targetType: PlanetType::Planet,
            missionType: 15,
            units: $units,
            resources: new Resources(0, 0, 0, 0),
            speedPercent: 1.0,
            holdingHours: 1,
            parent_id: 0,
            retreatAfterDefenderRetreat: false
        );

        $this->assertNotNull($mission);

        // Calculate exact travel time + holding time to reach arrival
        $travelTime = $mission->time_arrival - $mission->time_departure;
        $holdingTime = $mission->time_holding ?? 3600;
        $this->travel($travelTime + $holdingTime + 10)->seconds();

        // Trigger request to process fleet arrival
        $response = $this->get('/overview');
        $response->assertStatus(200);

        // Anomaly must now be marked as depleted
        $anomaly->refresh();
        $this->assertTrue((bool) $anomaly->is_depleted);

        // Player must have received the expedition exploration report
        $this->assertMessageReceivedAndContains('fleets', 'expeditions', [
            'wreck',
        ]);
    }

    /**
     * Test galaxy AJAX response returns active system anomalies.
     */
    public function test_galaxy_ajax_endpoint_includes_anomalies(): void
    {
        $galaxy = 1;
        $system = 345;

        // Create active anomaly in system 345
        GalaxyAnomaly::create([
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => 16,
            'type' => GalaxyAnomaly::TYPE_GRAVITATIONAL_RIFT,
            'intensity' => 75,
            'is_depleted' => false,
            'starts_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHours(3),
        ]);

        $response = $this->post('/ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $galaxy,
            'system' => $system,
        ]);

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertIsArray($data);
        $this->assertArrayHasKey('system', $data);
        $this->assertArrayHasKey('anomalies', $data['system']);
        $this->assertCount(1, $data['system']['anomalies']);

        $anomalyData = $data['system']['anomalies'][0];
        $this->assertEquals(GalaxyAnomaly::TYPE_GRAVITATIONAL_RIFT, $anomalyData['type']);
        $this->assertEquals(16, $anomalyData['position']);
        $this->assertEquals(75, $anomalyData['intensity']);
        $this->assertGreaterThan(0, $anomalyData['seconds_remaining']);
    }

    /**
     * Test bot autonomously dispatches an expedition fleet towards a local anomaly.
     */
    public function test_bot_dispatches_anomaly_exploration(): void
    {
        // Set daytime to prevent predictive night fleetsave from evacuating the test fleet
        $this->travelTo(Date::create(2024, 1, 1, 14, 0, 0));

        // Mark current test user as bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);

        $coords = $this->planetService->getPlanetCoordinates();

        // Provide necessary ships, resources for fuel and tech
        $this->planetAddResources(new Resources(10000, 10000, 100000, 0));
        $this->planetAddUnit('large_cargo', 10);
        $this->planetAddUnit('espionage_probe', 2);
        $this->playerSetResearchLevel('astrophysics', 2);
        $this->playerSetResearchLevel('computer_technology', 5);

        // Create an active Ancient Wreckage anomaly in bot's system
        GalaxyAnomaly::create([
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => 16,
            'type' => GalaxyAnomaly::TYPE_ANCIENT_WRECKAGE,
            'intensity' => 90,
            'is_depleted' => false,
            'starts_at' => Date::now()->subMinute(),
            'expires_at' => Date::now()->addHours(2),
        ]);

        // Process bot turn
        $botTurnService = resolve(BotTurnService::class);
        $botTurnService->processBotTurn($this->currentUserId, null, true);

        // Check if an expedition mission (15) was dispatched to position 16
        $dispatchedExpedition = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 15)
            ->where('galaxy_to', $coords->galaxy)
            ->where('system_to', $coords->system)
            ->where('position_to', 16)
            ->first();

        $this->assertNotNull($dispatchedExpedition, 'Bot should dispatch an anomaly expedition to explore Ancient Wreckage');
    }
}
