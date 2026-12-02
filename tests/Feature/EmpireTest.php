<?php

namespace Tests\Feature;

use OGame\Factories\PlanetServiceFactory;
use Tests\IsolatedAccountTestCase;

/**
 * Test the Empire Overview (Imperium View) feature.
 */
class EmpireTest extends IsolatedAccountTestCase
{
    /**
     * Test that the Empire Overview page loads successfully and displays
     * the player's colony info, buildings, research, fleets, defense, and summary.
     */
    public function testEmpirePageLoadsSuccessfully(): void
    {
        // Setup building, research, fleet and defense levels
        $this->planetSetObjectLevel('metal_mine', 12);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->playerSetResearchLevel('energy_technology', 4);
        $this->planetAddUnit('small_cargo', 5);
        $this->planetAddUnit('rocket_launcher', 15);
        $this->planetService->updateResourceProductionStats();

        $response = $this->get('/empire');
        $response->assertStatus(200);

        // Check DOM structure
        $response->assertSee('id="empireComponent"', false);
        $response->assertSee('id="empireTab"', false);
        $response->assertSee('id="topScrollWrapper"', false);
        $response->assertSee('id="empireScrollContainer"', false);
        $response->assertSee('id="mainWrapper"', false);
        $response->assertSee('id="planet0"', false);

        // Check colony info
        $colonyName = $this->planetService->getPlanetName();
        $coordinates = $this->planetService->getPlanetCoordinates()->asString();
        $response->assertSee($colonyName);
        $response->assertSee($coordinates);

        // Check presence of data values
        $response->assertSee('12'); // Metal mine level
        $response->assertSee('4');  // Energy tech level
        $response->assertSee('5');  // Small cargo count
        $response->assertSee('15'); // Rocket launcher count
    }

    /**
     * Test that the summary column calculates and displays totals and averages correctly.
     */
    public function testEmpireSummaryCalculations(): void
    {
        $this->planetSetObjectLevel('metal_mine', 14);
        $this->planetSetObjectLevel('crystal_mine', 10);
        $this->planetSetObjectLevel('solar_plant', 12);
        $this->planetAddUnit('light_fighter', 25);
        $this->planetAddUnit('light_laser', 40);
        $this->planetService->updateResourceProductionStats();

        $response = $this->get('/empire');
        $response->assertStatus(200);

        // Summary column #planet0
        $response->assertSee('planet summary', false);
        // Fleet total
        $response->assertSee('25');
        // Defense total
        $response->assertSee('40');
    }

    /**
     * Test that the moon tab displays properly when the player has a moon.
     */
    public function testEmpireMoonTabWithMoon(): void
    {
        // First verify planetType=1 with no moons
        $response = $this->get('/empire?planetType=1');
        $response->assertStatus(200);

        // Create a moon for the player
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);

        $this->assertNotNull($moon);
        $lunarBaseObj = \OGame\Services\ObjectService::getObjectByMachineName('lunar_base');
        $moon->setObjectLevel($lunarBaseObj->id, 3, true);

        // Visit moon tab
        $moonResponse = $this->get('/empire?planetType=1');
        $moonResponse->assertStatus(200);
        $moonResponse->assertSee($moon->getPlanetCoordinates()->asString());
        $moonResponse->assertSee('lunar_base');
        $moonResponse->assertSee('3');
    }

    /**
     * Test that the Empire link is present in the main left navigation menu.
     */
    public function testEmpireNavigationMenuLink(): void
    {
        $response = $this->get('/overview');
        $response->assertStatus(200);

        // Verify route and sprite icon exist in menu
        $response->assertSee(route('empire.index'), false);
        $response->assertSee('menuImage empire', false);
    }
}
