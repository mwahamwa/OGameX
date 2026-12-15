<?php

namespace Tests\Unit;

use OGame\Services\ObjectService;
use OGame\Services\SettingsService;
use Tests\UnitTestCase;

class ResourceProductionTest extends UnitTestCase
{
    /**
     * Set up common test components.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPlanetService();

        // Set the universe speed to 1x for this test.
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 8);
    }

    /**
     * Test metal mine production with positive energy production.
     */
    public function testMineProduction(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 20,
            'solar_plant_percent' => 10,
        ]);

        // Assertions for production values with positive energy
        $this->assertGreaterThan(1000, $this->planetService->getMetalProductionPerHour());
        $this->assertGreaterThan(1000, $this->planetService->getCrystalProductionPerHour());
        $this->assertGreaterThan(500, $this->planetService->getDeuteriumProductionPerHour());
    }

    /**
     * Test metal mine production with zero energy production.
     */
    public function testMineProductionNoEnergy(): void
    {
        $this->createAndSetPlanetModel([
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 0,
            'solar_plant_percent' => 10,
        ]);

        $position = $this->planetService->getPlanetCoordinates()->position;

        // Get the bonus for the planet position
        $bonus_planet_position_bonuses = $this->planetService->getProductionForPositionBonuses($position);

        // Assertions for production values with zero energy
        $this->assertEquals(240 * $bonus_planet_position_bonuses["metal"], $this->planetService->getMetalProductionPerHour());
        $this->assertEquals(120 * $bonus_planet_position_bonuses["crystal"], $this->planetService->getCrystalProductionPerHour());
        $this->assertEquals(0, $this->planetService->getDeuteriumProductionPerHour());
    }

    /**
     * Test solar satellite energy production.
     */
    public function testSolarSatelliteEnergyProduction(): void
    {
        $this->createAndSetPlanetModel([
            'solar_satellite' => 100,
            'solar_satellite_percent' => 10,
            'temp_max' => 100
        ]);

        $this->assertEquals(4000, $this->planetService->energyProduction()->get());
    }

    /**
     * Test that fusion plant energy production depends on deuterium storage.
     */
    public function testFusionPlantEnergyProductionScalesWithDeuterium(): void
    {
        // Test with positive deuterium production
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 20,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 1000, // Some deuterium in storage
        ]);

        $fullEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan(0, $fullEnergy, 'Fusion plant should produce energy when deuterium storage is above 0');

        // Test with negative deuterium production but deuterium still in storage
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 0,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 500, // Some deuterium in storage
        ]);

        $energyWithStorage = $this->planetService->energyProduction()->get();
        $this->assertEquals($fullEnergy, $energyWithStorage, 'Fusion plant should produce full energy when deuterium storage is above 0, regardless of production rate');

        // Test with positive deuterium production but no deuterium in storage
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 30,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 0, // No deuterium in storage
        ]);

        $noStorageEnergy = $this->planetService->energyProduction()->get();
        $this->assertGreaterThan(0, $noStorageEnergy, 'Fusion plant should produce energy when deuterium production is positive but deuterium storage is 0');

        // Test with negative deuterium production and no deuterium in storage
        $this->createAndSetPlanetModel([
            'deuterium_synthesizer' => 10,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 20,
            'fusion_plant_percent' => 10,
            'deuterium' => 0, // No deuterium in storage
        ]);

        $noStorageEnergy = $this->planetService->energyProduction()->get();
        $this->assertEquals(0, $noStorageEnergy, 'Fusion plant should produce no energy when deuterium storage is 0');
    }

    /**
     * Test Planet Position and Plasma Technology bonus application to both mine and planet position bonus
     * Note: Plasma Technology does not apply to basic income, but Planet Slot does apply to basic income
     */
    public function testPlanetSlotAndPlasmaProductionBonus(): void
    {
        $this->createAndSetUserTechModel([
            'plasma_technology' => 12,
        ]);

        // base values breakdown (8x speed)
        // basic: metal = 30 * 8 = 240, crystal = 15 * 8 = 120, deuterium = 0
        // metal mine lv 20 = 30 * 8 * 20 * 1.1 ** 20 = 32_292
        // crystal mine lv 20 = 20 * 8 * 20 * 1.1 ** 20 = 21_528
        // deuterium mine lv 20 = 8 * 10 * 20 * 1.1 ** 20 * (1.44 - 0.004 * 67) = 12_615
        //      planet max temp = 67

        // +35% metal production (basic + mine), +12% plasma tech
        $this->createAndSetPlanetModel([
            'planet' => 8,
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 50, // ensures 100% production factor
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $this->assertEquals(49_149, $this->planetService->getMetalProductionPerHour());
        $this->assertEquals(23_353, $this->planetService->getCrystalProductionPerHour());
        $this->assertEquals(13_115, $this->planetService->getDeuteriumProductionPerHour());

        // +40% crystal production, +7.92% (1+0.0066*12) plasma tech
        $this->createAndSetPlanetModel([
            'planet' => 1,
            'metal_mine_percent' => 10,
            'metal_mine' => 20,
            'crystal_mine_percent' => 10,
            'crystal_mine' => 20,
            'deuterium_synthesizer_percent' => 10,
            'deuterium_synthesizer' => 20,
            'solar_plant' => 50, // ensures 100% production factor
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $this->assertEquals(36_407, $this->planetService->getMetalProductionPerHour());
        $this->assertEquals(32_694, $this->planetService->getCrystalProductionPerHour());
        $this->assertEquals(13_115, $this->planetService->getDeuteriumProductionPerHour());
    }

    /**
     * Test that production values are consistent across all displays.
     * This verifies that tooltip, building popup, and resource settings all show the same values.
     */
    public function testProductionConsistencyAcrossDisplays(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 1,
            'metal_mine_percent' => 10,
            'crystal_mine' => 1,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 3,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Test metal mine
        $metal_from_database = $this->planetService->getMetalProductionPerHour();
        $metal_from_object = $this->planetService->getObjectProduction('metal_mine', 1)->metal->get();
        $this->assertEquals($metal_from_object, $metal_from_database - 30, 'Metal mine production should match between getObjectProduction and database (minus base income)');

        // Test crystal mine
        $crystal_from_database = $this->planetService->getCrystalProductionPerHour();
        $crystal_from_object = $this->planetService->getObjectProduction('crystal_mine', 1)->crystal->get();
        $this->assertEquals($crystal_from_object, $crystal_from_database - 15, 'Crystal mine production should match between getObjectProduction and database (minus base income)');

        // Test deuterium synthesizer
        $deuterium_from_database = $this->planetService->getDeuteriumProductionPerHour();
        $deuterium_from_object = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();
        $this->assertEquals($deuterium_from_object, $deuterium_from_database, 'Deuterium synthesizer production should match between getObjectProduction and database (no base income)');
    }

    /**
     * Test that production rounding is applied consistently with ceil() for positive resources.
     */
    public function testProductionRoundingConsistency(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 1,
            'metal_mine_percent' => 10,
            'crystal_mine' => 1,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 3,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Get production values
        $metal_production = $this->planetService->getObjectProduction('metal_mine', 1)->metal->get();
        $crystal_production = $this->planetService->getObjectProduction('crystal_mine', 1)->crystal->get();
        $deuterium_production = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();

        // Verify that production values are properly rounded (ceil for positive resources)
        $this->assertEquals((int)$metal_production, $metal_production, 'Metal production should be rounded to integer');
        $this->assertEquals((int)$crystal_production, $crystal_production, 'Crystal production should be rounded to integer');
        $this->assertEquals((int)$deuterium_production, $deuterium_production, 'Deuterium production should be rounded to integer');

        // Verify positive production values (with base formula at level 1)
        // Metal: 30 * 1 * 1.1^1 = 33
        $this->assertEquals(33, $metal_production, 'Metal mine level 1 should produce 33/hour at 1x speed');
        // Crystal: 20 * 1 * 1.1^1 = 22
        $this->assertEquals(22, $crystal_production, 'Crystal mine level 1 should produce 22/hour at 1x speed');
        // Deuterium: 10 * 1 * 1.1^1 * (1.44 - 0.004 * 67) = 12.892 -> ceil(12.892) = 13
        $this->assertEquals(13, $deuterium_production, 'Deuterium synthesizer level 1 should produce 13/hour (ceil) at 1x speed');
    }

    /**
     * Test production calculations for all resource buildings at various levels.
     */
    public function testAllBuildingProductionCalculations(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'solar_plant' => 10,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Test Metal Mine at levels 1-3
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 1, 'metal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(33, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 2, 'metal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(73, $this->planetService->getObjectProduction('metal_mine', 2)->metal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 3, 'metal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(120, $this->planetService->getObjectProduction('metal_mine', 3)->metal->get());

        // Test Crystal Mine at levels 1-3
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 1, 'crystal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(22, $this->planetService->getObjectProduction('crystal_mine', 1)->crystal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 2, 'crystal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(49, $this->planetService->getObjectProduction('crystal_mine', 2)->crystal->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 3, 'crystal_mine_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10]);
        $this->assertEquals(80, $this->planetService->getObjectProduction('crystal_mine', 3)->crystal->get());

        // Test Deuterium Synthesizer at levels 1-3
        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 1, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        $this->assertEquals(13, $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 2, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        // Actual calculation: 10 * 2 * 1.1^2 * (1.44 - 0.004 * 67) = 28.3624 -> ceil = 29
        $this->assertEquals(29, $this->planetService->getObjectProduction('deuterium_synthesizer', 2)->deuterium->get());

        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 3, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 10, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        $this->assertEquals(47, $this->planetService->getObjectProduction('deuterium_synthesizer', 3)->deuterium->get());
    }

    /**
     * Test production calculations at higher levels to ensure exponential formula works correctly.
     */
    public function testProductionAtHigherLevels(): void
    {
        // Set economy speed to 1 for easier verification
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'solar_plant' => 30,
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        // Test Metal Mine at levels 5, 10, 15, 20
        // Level 5: 30 * 5 * 1.1^5 = 242.309... -> ceil = 243, but floor(242.309...) + planet_slot floor(...) may yield 242
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 5, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        // Actual result is 242 due to floor operations in planet_slot calculation
        $this->assertEquals(242, $this->planetService->getObjectProduction('metal_mine', 5)->metal->get());

        // Level 10: 30 * 10 * 1.1^10 = 778.1... -> ceil = 779
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 10, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(779, $this->planetService->getObjectProduction('metal_mine', 10)->metal->get());

        // Level 15: 30 * 15 * 1.1^15 = 1878.4... -> ceil = 1879, but with floor operations yields 1880
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 15, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(1880, $this->planetService->getObjectProduction('metal_mine', 15)->metal->get());

        // Level 20: 30 * 20 * 1.1^20 = 4038.4... -> with floor operations yields 4037
        $this->createAndSetPlanetModel(['planet' => 5, 'metal_mine' => 20, 'metal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(4037, $this->planetService->getObjectProduction('metal_mine', 20)->metal->get());

        // Test Crystal Mine at levels 5, 10, 15
        // Level 5: 20 * 5 * 1.1^5 = 161.5... -> ceil = 162
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 5, 'crystal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(162, $this->planetService->getObjectProduction('crystal_mine', 5)->crystal->get());

        // Level 10: 20 * 10 * 1.1^10 = 518.7... -> ceil = 519
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 10, 'crystal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(519, $this->planetService->getObjectProduction('crystal_mine', 10)->crystal->get());

        // Level 15: 20 * 15 * 1.1^15 = 1252.3... -> with floor operations yields 1254
        $this->createAndSetPlanetModel(['planet' => 5, 'crystal_mine' => 15, 'crystal_mine_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10]);
        $this->assertEquals(1254, $this->planetService->getObjectProduction('crystal_mine', 15)->crystal->get());

        // Test Deuterium Synthesizer at levels 5, 10 (with temperature dependency)
        // Level 5: 10 * 5 * 1.1^5 * (1.44 - 0.004 * 67) = 94.375... -> with floor operations yields 95
        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 5, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        $this->assertEquals(95, $this->planetService->getObjectProduction('deuterium_synthesizer', 5)->deuterium->get());

        // Level 10: 10 * 10 * 1.1^10 * (1.44 - 0.004 * 67) = 303.98... -> with floor operations yields 304
        $this->createAndSetPlanetModel(['planet' => 5, 'deuterium_synthesizer' => 10, 'deuterium_synthesizer_percent' => 10, 'solar_plant' => 30, 'solar_plant_percent' => 10, 'temp_min' => 27, 'temp_max' => 67]);
        $this->assertEquals(304, $this->planetService->getObjectProduction('deuterium_synthesizer', 10)->deuterium->get());
    }

    /**
     * Test production with different economy speeds.
     */
    public function testProductionWithDifferentEconomySpeeds(): void
    {
        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 1,
            'metal_mine_percent' => 10,
            'solar_plant' => 3,
            'solar_plant_percent' => 10,
        ]);

        // Test at 1x speed
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(33, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        // Test at 2x speed: 30 * 1 * 1.1^1 * 2 = 66
        $settingsService->set('economy_speed', 2);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(66, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        // Test at 5x speed: 30 * 1 * 1.1^1 * 5 = 165
        $settingsService->set('economy_speed', 5);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(165, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());

        // Test at 10x speed: 30 * 1 * 1.1^1 * 10 = 330
        $settingsService->set('economy_speed', 10);
        $this->planetService->updateResourceProductionStats(false);
        $this->assertEquals(330, $this->planetService->getObjectProduction('metal_mine', 1)->metal->get());
    }

    /**
     * Test that production factor (energy shortage) affects all mines correctly.
     */
    public function testProductionFactorAffectsAllMines(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        // Create scenario with insufficient energy (50% production factor)
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'crystal_mine' => 10,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 10,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5, // Not enough energy
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $production_factor = $this->planetService->getResourceProductionFactor();

        // With energy shortage, production factor should be less than 100%
        $this->assertLessThan(100, $production_factor, 'Production factor should be less than 100% with insufficient energy');

        // Total production should be reduced by the production factor
        $metal_production = $this->planetService->getMetalProductionPerHour();
        $base_income = $this->planetService->getPlanetBasicIncome();

        // Metal production should be: base + (mine_production * factor)
        // With energy shortage, total production should be less than full production
        $this->assertLessThan(30 + 779, $metal_production, 'Metal production should be reduced by production factor');
    }

    /**
     * Test that production factor (energy shortage) only affects resources and not energy.
     */
    public function testProductionFactorDoesNotAffectEnergy(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Create scenario with insufficient energy (production factor below 100%)
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'metal_mine' => 10,
            'metal_mine_percent' => 10,
            'crystal_mine' => 10,
            'crystal_mine_percent' => 10,
            'deuterium_synthesizer' => 10,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5, // Not enough energy
            'solar_plant_percent' => 10,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $production_factor = $this->planetService->getResourceProductionFactor();
        $this->assertLessThan(100, $production_factor, 'Production factor should be less than 100% with insufficient energy');

        // Energy consumption of a mine must be the same with and without production factor applied.
        $metal_mine_production = $this->planetService->getObjectProduction('metal_mine');
        $metal_mine_production_nominal = $this->planetService->getObjectProduction('metal_mine', null, true);
        $this->assertEquals($metal_mine_production_nominal->energy->get(), $metal_mine_production->energy->get(), 'Mine energy consumption should not be reduced by production factor');
        $this->assertLessThan($metal_mine_production_nominal->metal->get(), $metal_mine_production->metal->get(), 'Mine metal production should be reduced by production factor');

        // Energy production of a solar plant must be the same with and without production factor applied.
        $solar_plant_production = $this->planetService->getObjectProduction('solar_plant');
        $solar_plant_production_nominal = $this->planetService->getObjectProduction('solar_plant', null, true);
        $this->assertEquals($solar_plant_production_nominal->energy->get(), $solar_plant_production->energy->get(), 'Solar plant energy production should not be reduced by production factor');
    }

    /**
     * Test deuterium production at different temperatures.
     */
    public function testDeuteriumProductionTemperatureDependency(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset plasma technology to 0 to ensure clean state
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        // Test at cold temperature (higher production)
        // Temp max = 10
        // Formula: 10 * 1 * 1.1^1 * (1.44 - 0.004 * 10) = 15.4 -> ceil = 16
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5,
            'solar_plant_percent' => 10,
            'temp_min' => 0,
            'temp_max' => 10,
        ]);
        $cold_production = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();
        $this->assertEquals(16, $cold_production);

        // Test at hot temperature (lower production)
        // Temp max = 120
        // Formula: 10 * 1 * 1.1^1 * (1.44 - 0.004 * 120) = 10.56 -> ceil = 11
        $this->createAndSetPlanetModel([
            'planet' => 5, // Position 5 has no position bonuses
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'solar_plant' => 5,
            'solar_plant_percent' => 10,
            'temp_min' => 100,
            'temp_max' => 120,
        ]);
        $hot_production = $this->planetService->getObjectProduction('deuterium_synthesizer', 1)->deuterium->get();
        $this->assertEquals(11, $hot_production);

        // Cold planets should produce more deuterium than hot planets
        $this->assertGreaterThan($hot_production, $cold_production, 'Cold planets should produce more deuterium than hot planets');
    }

    /**
     * Test that solar satellite energy production scales with planet max temperature.
     */
    public function testSolarSatelliteEnergyScalingByTemperature(): void
    {
        // Hot planet (position near sun, temp_max = 100) -> floor((100 + 140) / 6) = 40 energy per satellite
        $this->createAndSetPlanetModel([
            'solar_satellite' => 10,
            'solar_satellite_percent' => 10,
            'temp_max' => 100,
        ]);
        $this->assertEquals(400, $this->planetService->energyProduction()->get());

        // Cold planet (position far from sun, temp_max = -50) -> floor((-50 + 140) / 6) = 15 energy per satellite
        $this->createAndSetPlanetModel([
            'solar_satellite' => 10,
            'solar_satellite_percent' => 10,
            'temp_max' => -50,
        ]);
        $this->assertEquals(150, $this->planetService->energyProduction()->get());

        // Extreme subzero planet (temp_max = -150) -> clamped to 0 energy
        $this->createAndSetPlanetModel([
            'solar_satellite' => 10,
            'solar_satellite_percent' => 10,
            'temp_max' => -150,
        ]);
        $this->assertEquals(0, $this->planetService->energyProduction()->get());
    }

    /**
     * Test Issue #1660: Production factor uses exact float ratio for mine output instead of floor whole percent.
     */
    public function testProductionFactorRatioPreservesExactDecimalsForMineOutput(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        // Reset tech bonuses
        $this->createAndSetUserTechModel([
            'plasma_technology' => 0,
        ]);

        // Scenario: Solar plant provides less than 100% of required energy with non-integer percentage ratio.
        // Solar plant level 10: 22 * 10 * 1.1^10 = 570.6 -> floor = 570 energy.
        // Metal mine level 15: 10 * 15 * 1.1^15 = 626.5 -> floor = 626 energy.
        // Ratio = 570 / 626 = ~0.910543... (~91.05%)
        $this->createAndSetPlanetModel([
            'planet' => 5, // No position bonuses
            'metal_mine' => 15,
            'metal_mine_percent' => 10,
            'solar_plant' => 10,
            'solar_plant_percent' => 10,
        ]);

        $integerPercent = $this->planetService->getResourceProductionFactor();
        $exactRatio = $this->planetService->getResourceProductionFactorRatio();

        $this->assertEquals((int) floor($exactRatio * 100), $integerPercent, 'Integer percentage should match floor of exact ratio * 100');
        $this->assertGreaterThan($integerPercent / 100, $exactRatio, 'Exact ratio should be greater than truncated percent');
        $this->assertLessThan(($integerPercent + 1) / 100, $exactRatio, 'Exact ratio should be less than next whole percent');

        $metalMine = ObjectService::getGameObjectsWithProductionByMachineName('metal_mine');
        $nominalIndex = $this->planetService->getObjectProductionIndex($metalMine, 15, true);
        $actualIndex = $this->planetService->getObjectProductionIndex($metalMine, 15, false);

        // The actual mine metal output must be computed using exactRatio, NOT the floor integer percentage
        $expectedExact = $nominalIndex->mine->metal->get() * $exactRatio;
        $wrongTruncated = $nominalIndex->mine->metal->get() * ($integerPercent / 100);

        $this->assertEqualsWithDelta($expectedExact, $actualIndex->mine->metal->get(), 0.0001, 'Mine output should use exact float ratio');
        $this->assertGreaterThan($wrongTruncated, $actualIndex->mine->metal->get(), 'Mine output should be higher than truncated percentage output');
    }

    /**
     * Test Issue #1661: Fusion reactor deuterium consumption is not reduced by energy shortage production factor.
     */
    public function testFusionReactorDeuteriumConsumptionNotReducedByProductionFactor(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        $this->createAndSetUserTechModel([
            'energy_technology' => 5,
        ]);

        // Fusion reactor level 5 consumes deuterium: -10 * 5 * (1.1^5) = -80.5255...
        // Solar plant level 5 provides some energy, but metal mine level 15 consumes much more energy -> energy deficit
        $this->createAndSetPlanetModel([
            'planet' => 5,
            'metal_mine' => 15,
            'metal_mine_percent' => 10,
            'solar_plant' => 5,
            'solar_plant_percent' => 10,
            'fusion_plant' => 5,
            'fusion_plant_percent' => 10,
            'deuterium' => 100000,
        ]);

        $productionFactorRatio = $this->planetService->getResourceProductionFactorRatio();
        $this->assertLessThan(1.0, $productionFactorRatio, 'Planet should be in an energy deficit');

        $fusionNominal = $this->planetService->getObjectProduction('fusion_plant', 5, true);
        $fusionActual = $this->planetService->getObjectProduction('fusion_plant', 5, false);

        // Negative deuterium consumption must NOT be reduced by production factor
        $this->assertEquals($fusionNominal->deuterium->get(), $fusionActual->deuterium->get(), 'Fusion reactor deuterium consumption must not be reduced by production factor');
        $this->assertLessThan(0, $fusionActual->deuterium->get(), 'Fusion reactor deuterium consumption must be negative');
    }

    /**
     * Test that fusion plant energy stays active at 0 stored deuterium whenever
     * deuterium synthesizer production >= fusion consumption (net deuterium >= 0),
     * and only shuts down when net deuterium production is negative.
     */
    public function testFusionPlantZeroStorageUsesNetDeuteriumProduction(): void
    {
        $settingsService = resolve(SettingsService::class);
        $settingsService->set('economy_speed', 1);

        $this->createAndSetUserTechModel([
            'energy_technology' => 5,
            'plasma_technology' => 0,
        ]);

        // Fusion Lv.1 consumes ~11 deut/h and produces ~44 energy;
        // Deut Synth Lv.1 at temp_max=67 produces ~13 deut/h (F < S < 2F).
        // With deuterium=0, net deut >= 0 so fusion plant MUST keep producing energy.
        $this->createAndSetPlanetModel([
            'planet' => 5,
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 1,
            'fusion_plant_percent' => 10,
            'deuterium' => 0,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $this->assertGreaterThan(0, $this->planetService->energyProduction()->get(), 'Fusion plant should keep producing energy when deut synth covers its consumption');

        // Fusion Lv.5 consumes ~81 deut/h while Deut Synth Lv.1 only produces ~13 deut/h (net < 0).
        // With deuterium=0, fusion energy must drop to 0.
        $this->createAndSetPlanetModel([
            'planet' => 5,
            'deuterium_synthesizer' => 1,
            'deuterium_synthesizer_percent' => 10,
            'fusion_plant' => 5,
            'fusion_plant_percent' => 10,
            'deuterium' => 0,
            'temp_min' => 27,
            'temp_max' => 67,
        ]);

        $this->assertEquals(0, $this->planetService->energyProduction()->get(), 'Fusion plant should shut down at 0 stored deut when consumption exceeds production');
    }
}
