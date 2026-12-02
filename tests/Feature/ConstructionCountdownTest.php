<?php

namespace Tests\Feature;

use OGame\Models\Resources;
use Tests\IsolatedAccountTestCase;

/**
 * Test the "Construction possible in..." countdown feature (Issue #20).
 */
class ConstructionCountdownTest extends IsolatedAccountTestCase
{
    /**
     * Test getTimeUntilResourcesAvailable calculation on PlanetService.
     */
    public function testGetTimeUntilResourcesAvailableLogic(): void
    {
        // 1. When resources are already sufficient, returns 0
        $price = new Resources(50, 20, 0, 0);
        $this->planetAddResources(new Resources(100, 50, 10, 0));
        $this->assertEquals(0, $this->planetService->getTimeUntilResourcesAvailable($price));

        // 2. When resources are insufficient and passive production is active, returns positive seconds
        $this->planetSetObjectLevel('metal_mine', 5);
        $this->planetSetObjectLevel('crystal_mine', 5);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $planet = $this->planetService->getPlanet();
        $this->assertNotNull($planet);
        $planet->metal = 0;
        $planet->crystal = 0;
        $planet->save();
        $this->planetService->reloadPlanet();

        $expensivePrice = new Resources(1000, 500, 0, 0);

        $timeUntil = $this->planetService->getTimeUntilResourcesAvailable($expensivePrice);
        $this->assertNotNull($timeUntil);
        $this->assertGreaterThan(0, $timeUntil);

        // 3. When missing resource has 0 production (e.g. deuterium needed but 0 deuterium production)
        $deutPrice = new Resources(100, 50, 500, 0);
        $planet->deuterium = 0;
        $planet->save();
        $this->planetService->reloadPlanet();

        // Ensure deuterium production is zero
        $this->planetSetObjectLevel('deuterium_synthesizer', 0);
        $this->planetService->updateResourceProductionStats();

        $timeUntilDeut = $this->planetService->getTimeUntilResourcesAvailable($deutPrice);
        $this->assertNull($timeUntilDeut);

        // 4. When required resource exceeds storage capacity, returns null
        $hugePrice = new Resources(999999999, 100, 0, 0);
        $timeUntilHuge = $this->planetService->getTimeUntilResourcesAvailable($hugePrice);
        $this->assertNull($timeUntilHuge);
    }

    /**
     * Test that supplies view displays the countdown for unaffordable buildings.
     */
    public function testSuppliesPageShowsCountdownForUnaffordableBuildings(): void
    {
        // Set up active mine production but zero balance
        $this->planetSetObjectLevel('metal_mine', 5);
        $this->planetSetObjectLevel('crystal_mine', 5);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $planet = $this->planetService->getPlanet();
        $this->assertNotNull($planet);
        $planet->metal = 0;
        $planet->crystal = 0;
        $planet->save();
        $this->planetService->reloadPlanet();

        $response = $this->get('/resources');
        $response->assertStatus(200);

        // Check that tooltip contains the "Construction possible in" string
        $response->assertSee(__('t_ingame.buildings.not_enough_resources'), false);
        $response->assertSee('Construction possible in:', false);
    }

    /**
     * Test that technology details AJAX response includes countdown when unaffordable.
     */
    public function testTechnologyDetailsAjaxIncludesCountdown(): void
    {
        $this->planetSetObjectLevel('metal_mine', 5);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetService->updateResourceProductionStats();

        $planet = $this->planetService->getPlanet();
        $this->assertNotNull($planet);
        $planet->metal = 0;
        $planet->crystal = 0;
        $planet->save();
        $this->planetService->reloadPlanet();

        // Request details for metal mine (id 1)
        $response = $this->get('/ajax/resources?technology=1');
        $response->assertStatus(200);

        $content = $response->json('content.technologydetails');
        $this->assertNotNull($content);
        $this->assertStringContainsString('possible_in_wrap', $content);
        $this->assertStringContainsString('Construction possible in:', $content);
        $this->assertStringContainsString('var buildableAt =', $content);
    }
}
