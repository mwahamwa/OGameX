<?php

namespace Modules\ShipArchitect\Tests\Unit;

use Modules\ShipArchitect\Services\ShipArchitectService;
use Tests\TestCase;

class ShipArchitectCostAndRapidFireTest extends TestCase
{
    private ShipArchitectService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ShipArchitectService();
    }

    /**
     * Test base chassis stats calculation.
     */
    public function test_base_chassis_calculation(): void
    {
        $stats = $this->service->calculateDesignStats([
            'base_chassis' => 'light',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
        ]);

        $this->assertGreaterThanOrEqual(2000, $stats['cost_metal']);
        $this->assertGreaterThanOrEqual(1000, $stats['cost_crystal']);
        $this->assertSame($stats['cost_metal'] + $stats['cost_crystal'], $stats['structural_integrity']);
        $this->assertGreaterThan(0, $stats['attack']);
        $this->assertGreaterThan(0, $stats['speed']);
    }

    /**
     * Test universal rapid fire increases deuterium, crystal and surcharge.
     */
    public function test_rapidfire_increases_deuterium_and_cost(): void
    {
        $baseStats = $this->service->calculateDesignStats([
            'base_chassis' => 'medium',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [],
        ]);

        $rfStats = $this->service->calculateDesignStats([
            'base_chassis' => 'medium',
            'hull_module' => 'standard',
            'weapon_module' => 'laser',
            'engine_module' => 'combustion',
            'special_module' => 'none',
            'rapidfire_settings' => [
                'cruiser' => 5,
                'rocket_launcher' => 10,
                'plasma_turret' => 3,
                'small_cargo' => 5,
            ],
        ]);

        // Deuterium and Crystal should be significantly higher due to advanced targeting computation
        $this->assertGreaterThan($baseStats['cost_deuterium'], $rfStats['cost_deuterium']);
        $this->assertGreaterThan($baseStats['cost_crystal'], $rfStats['cost_crystal']);
        $this->assertGreaterThan($baseStats['engineering_cost'], $rfStats['engineering_cost']);
        $this->assertGreaterThan($baseStats['surcharge_multiplier'], $rfStats['surcharge_multiplier']);
        $this->assertSame(4, $rfStats['rf_targets_count']);

        // Structural integrity rule always holds
        $this->assertSame($rfStats['cost_metal'] + $rfStats['cost_crystal'], $rfStats['structural_integrity']);
    }

    /**
     * Test all 17 ships and 8 defenses can be targeted by rapid fire.
     */
    public function test_all_units_can_be_targeted_by_rapidfire(): void
    {
        $allTargets = config('shiparchitect.rapidfire_targets', []);
        $this->assertCount(25, $allTargets); // 17 ships + 8 defenses

        $rfSettings = [];
        foreach (array_keys($allTargets) as $targetKey) {
            $rfSettings[$targetKey] = 3;
        }

        $stats = $this->service->calculateDesignStats([
            'base_chassis' => 'capital',
            'hull_module' => 'composite',
            'weapon_module' => 'plasma',
            'engine_module' => 'hyperspace',
            'special_module' => 'tactical_sensors',
            'rapidfire_settings' => $rfSettings,
        ]);

        $this->assertSame(25, $stats['rf_targets_count']);
        $this->assertGreaterThan(100000, $stats['cost_deuterium']);
        $this->assertSame($stats['cost_metal'] + $stats['cost_crystal'], $stats['structural_integrity']);
    }
}
