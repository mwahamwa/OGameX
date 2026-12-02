<?php

namespace Tests\Feature;

use OGame\Services\BuildingQueueService;
use OGame\Services\SettingsService;
use OGame\Services\UnitQueueService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for construction_speed and minimum_construction_time_on settings.
 */
class ConstructionSpeedSettingTest extends IsolatedAccountTestCase
{
    private function grantAdminRole(): void
    {
        $authUser = auth()->user();
        if ($authUser === null) {
            $this->fail('Not authenticated.');
        }
        $this->artisan('ogamex:admin:assign-role', ['username' => $authUser->username]);
    }

    /**
     * Test admin can update construction_speed and minimum_construction_time_on.
     */
    public function testAdminCanSaveConstructionSpeedSettings(): void
    {
        $this->grantAdminRole();

        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);

        $response = $this->post('/admin/server-settings', [
            '_token' => csrf_token(),
            'universe_name' => 'TestUniverse',
            'fleet_speed_war' => 1,
            'fleet_speed_holding' => 1,
            'fleet_speed_peaceful' => 1,
            'economy_speed' => 10,
            'research_speed' => 5,
            'construction_speed' => 4,
            'minimum_construction_time_on' => 0,
            'basic_income_metal' => 30,
            'basic_income_crystal' => 15,
            'basic_income_deuterium' => 0,
            'basic_income_energy' => 0,
            'registration_planet_amount' => 1,
            'planet_fields_bonus' => 0,
            'dark_matter_bonus' => 12000,
            'espionage_probe_capacity_on' => 1,
            'deuterium_consumption' => '0.7',
            'alliance_combat_system_on' => 1,
            'alliance_cooldown_days' => 3,
            'debris_field_from_ships' => 30,
            'debris_field_from_defense' => 0,
            'maximum_moon_chance' => 20,
            'number_of_galaxies' => 9,
            'number_of_systems' => 499,
            'battle_engine' => 'php',
            'hamill_probability' => 1000,
        ]);

        $response->assertRedirect(route('admin.serversettings.index'));

        $this->assertSame(4, $settings->constructionSpeed());
        $this->assertFalse($settings->minimumConstructionTimeOn());
    }

    /**
     * Test construction_speed scales building construction time inversely.
     */
    public function testConstructionSpeedScalesBuildingTime(): void
    {
        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);
        $settings->set('economy_speed', 1);
        $settings->set('construction_speed', 1);
        $settings->set('minimum_construction_time_on', 1);

        $baseTime = $this->planetService->getBuildingConstructionTime('metal_mine');

        $settings->set('construction_speed', 2);
        $halfTime = $this->planetService->getBuildingConstructionTime('metal_mine');

        $this->assertGreaterThan(0, $baseTime);
        $this->assertLessThanOrEqual($baseTime, $halfTime);
    }

    /**
     * Test minimum_construction_time_on allows 0s when disabled.
     */
    public function testMinimumConstructionTimeCanBeZero(): void
    {
        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);
        $settings->set('economy_speed', 100000);
        $settings->set('construction_speed', 100000);

        // With minimum enabled (1s)
        $settings->set('minimum_construction_time_on', 1);
        $timeWithMin = $this->planetService->getBuildingConstructionTime('metal_mine');
        $this->assertSame(1, $timeWithMin);

        // With minimum disabled (0s)
        $settings->set('minimum_construction_time_on', 0);
        $timeWithoutMin = $this->planetService->getBuildingConstructionTime('metal_mine');
        $this->assertSame(0, $timeWithoutMin);
    }

    /**
     * Test building finishes immediately when 0s build time.
     */
    public function testBuildingQueueInstantCompletionWhenZeroSeconds(): void
    {
        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);
        $settings->set('economy_speed', 100000);
        $settings->set('construction_speed', 100000);
        $settings->set('minimum_construction_time_on', 0);

        $this->planetAddResources(new \OGame\Models\Resources(100000, 100000, 100000, 0));

        $initialLevel = $this->planetService->getObjectLevel('metal_mine');

        /** @var BuildingQueueService $buildingQueueService */
        $buildingQueueService = app(BuildingQueueService::class);
        $buildingQueueService->add($this->planetService, 1);

        $this->planetService->reloadPlanet();
        $newLevel = $this->planetService->getObjectLevel('metal_mine');

        $this->assertSame($initialLevel + 1, $newLevel);
    }

    /**
     * Test unit queue finishes immediately when 0s build time.
     */
    public function testUnitQueueInstantCompletionWhenZeroSeconds(): void
    {
        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);
        $settings->set('economy_speed', 100000);
        $settings->set('construction_speed', 100000);
        $settings->set('minimum_construction_time_on', 0);

        $this->planetSetObjectLevel('shipyard', 1);
        $this->planetAddResources(new \OGame\Models\Resources(100000, 100000, 100000, 0));

        $initialCount = $this->planetService->getObjectAmount('solar_satellite');

        /** @var UnitQueueService $unitQueueService */
        $unitQueueService = app(UnitQueueService::class);
        $unitQueueService->add($this->planetService, 212, 5);

        $this->planetService->reloadPlanet();
        $newCount = $this->planetService->getObjectAmount('solar_satellite');

        $this->assertSame($initialCount + 5, $newCount);
    }
}
