<?php

namespace Modules\ProjectOrion\Tests\Unit;

use Modules\ProjectOrion\Services\ControlCenterService;
use Modules\ProjectOrion\Services\LithiumService;
use OGame\Services\ObjectService;
use Tests\TestCase;

class LithiumAndControlCenterFormulaTest extends TestCase
{
    public function test_ias_hourly_lithium_rates_match_official_values(): void
    {
        $lithiumService = app(LithiumService::class);

        $this->assertSame(0, $lithiumService->getHourlyLithiumRate(0));
        $this->assertSame(220, $lithiumService->getHourlyLithiumRate(1));
        $this->assertSame(12531, $lithiumService->getHourlyLithiumRate(15));
        $this->assertGreaterThan(12531, $lithiumService->getHourlyLithiumRate(15, 5));
    }

    public function test_official_conversion_ratios(): void
    {
        $lithiumService = app(LithiumService::class);

        $this->assertSame(1, $lithiumService->getConversionRatio('deuterium'));
        $this->assertSame(2, $lithiumService->getConversionRatio('crystal'));
        $this->assertSame(3, $lithiumService->getConversionRatio('metal'));
        $this->assertSame(100, $lithiumService->getConversionRatio('food'));
    }

    public function test_ias_game_object_definition_and_price_scaling(): void
    {
        $ias = ObjectService::getObjectByMachineName('interstellar_anomaly_scanner');

        $this->assertSame(38, $ias->id);
        $this->assertTrue($ias->consumesPlanetField);

        $lvl1 = ObjectService::getObjectRawPrice('interstellar_anomaly_scanner', 1);
        $this->assertSame(84.0, $lvl1->metal->get());
        $this->assertSame(42.0, $lvl1->crystal->get());
        $this->assertSame(14.0, $lvl1->deuterium->get());

        $lvl2 = ObjectService::getObjectRawPrice('interstellar_anomaly_scanner', 2);
        $this->assertSame(126.0, $lvl2->metal->get());
        $this->assertSame(63.0, $lvl2->crystal->get());
        $this->assertSame(21.0, $lvl2->deuterium->get());
    }

    public function test_control_center_has_nine_buildings_and_cost_scaling(): void
    {
        $controlCenter = app(ControlCenterService::class);
        $definitions = $controlCenter->getBuildingsDefinition();

        $this->assertCount(9, $definitions);

        $lvl1 = $controlCenter->getUpgradeCost('metal_yield_booster', 1);
        $lvl2 = $controlCenter->getUpgradeCost('metal_yield_booster', 2);

        $this->assertSame(112500.0, $lvl1->metal->get());
        $this->assertSame(168750.0, $lvl2->metal->get());
    }
}
