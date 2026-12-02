<?php

namespace Tests\Feature;

use OGame\Services\ObjectService;
use Tests\FleetDispatchTestCase;

/**
 * Feature tests for fleet dispatch cargo calculations and assistance buttons.
 */
class FleetDispatchCargoCalculationTest extends FleetDispatchTestCase
{
    /**
     * Prepare the planet for the test.
     */
    protected function basicSetup(): void
    {
        $this->planetSetObjectLevel('shipyard', 4);
        $this->playerSetResearchLevel('combustion_drive', 6);
        $this->planetAddUnit('small_cargo', 10);
        $this->planetAddUnit('large_cargo', 5);
    }

    /**
     * Test fleet index page renders and contains dynamic ships_data with base cargo capacities.
     */
    public function testFleetIndexContainsBaseCargoCapacities(): void
    {
        $this->basicSetup();

        $response = $this->get('/fleet');
        $response->assertStatus(200);

        // Verify the view received ships_data
        $shipsData = $response->viewData('ships_data');
        $this->assertIsArray($shipsData);
        $this->assertArrayHasKey(202, $shipsData); // Small Cargo
        $this->assertArrayHasKey(203, $shipsData); // Large Cargo

        // Base values without Hyperspace tech
        $this->assertEquals(5000, $shipsData[202]['baseCargoCapacity']);
        $this->assertEquals(25000, $shipsData[203]['baseCargoCapacity']);

        // Check HTML contains the cargo buttons
        $response->assertSee('id="loadSmallCargos"', false);
        $response->assertSee('id="loadLargeCargos"', false);
        $response->assertSee('id="loadOptimalCargos"', false);
    }

    /**
     * Test fleet index ships_data dynamically updates cargo capacity with Hyperspace Technology.
     */
    public function testFleetIndexCargoCapacitiesIncreaseWithHyperspaceTech(): void
    {
        $this->basicSetup();

        // Level 10 Hyperspace Technology (+50% cargo capacity: +5% per level)
        $this->playerSetResearchLevel('hyperspace_technology', 10);

        $response = $this->get('/fleet');
        $response->assertStatus(200);

        $shipsData = $response->viewData('ships_data');
        $this->assertIsArray($shipsData);

        // 5000 * 1.5 = 7500
        $this->assertEquals(7500, $shipsData[202]['baseCargoCapacity']);
        // 25000 * 1.5 = 37500
        $this->assertEquals(37500, $shipsData[203]['baseCargoCapacity']);
    }

    /**
     * Test all standard ships have valid cargo, speed, and fuel consumption in ships_data.
     */
    public function testAllStandardShipsArePresentInShipsData(): void
    {
        $this->basicSetup();

        $response = $this->get('/fleet');
        $response->assertStatus(200);

        $shipsData = $response->viewData('ships_data');
        $shipObjects = ObjectService::getShipObjects();

        foreach ($shipObjects as $shipObject) {
            $this->assertArrayHasKey($shipObject->id, $shipsData);
            $this->assertArrayHasKey('baseCargoCapacity', $shipsData[$shipObject->id]);
            $this->assertArrayHasKey('fuelConsumption', $shipsData[$shipObject->id]);
            $this->assertArrayHasKey('speed', $shipsData[$shipObject->id]);
            $this->assertGreaterThanOrEqual(0, $shipsData[$shipObject->id]['baseCargoCapacity']);
            $this->assertGreaterThanOrEqual(0, $shipsData[$shipObject->id]['speed']);
        }
    }
}
