<?php

namespace Tests\Feature\Lifeforms;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use OGame\Enums\LifeformType;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\LifeformService;
use Tests\TestCase;

class LifeformIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private LifeformService $lifeformService;
    private Planet $planet;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lifeformService = new LifeformService();
        $this->user = User::factory()->create();
        $this->planet = Planet::factory()->create([
            'user_id' => $this->user->id,
            'galaxy' => 1,
            'system' => 1,
            'planet' => 1,
            'metal_mine' => 10,
            'crystal_mine' => 10,
            'deuterium_synthesizer' => 10,
            'solar_plant' => 20,
        ]);
    }

    /**
     * Test that Lifeform building upgrades increase metal production.
     */
    public function test_lifeform_building_increases_metal_production(): void
    {
        $planetServiceFactory = resolve(PlanetServiceFactory::class);
        $planetService = $planetServiceFactory->make($this->planet->id);
        $this->assertNotNull($planetService);

        $planetService->updateResourceProductionStats();
        $baseMetalProduction = $planetService->getMetalProductionPerHour();

        // Choose Rocktal species and upgrade Rune Forge (12104)
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::ROCKTAL);

        // Building 12104 provides metal_production bonus
        for ($i = 0; $i < 5; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 12104);
        }

        $planetService = $planetServiceFactory->make($this->planet->id);
        $this->assertNotNull($planetService);
        $planetService->updateResourceProductionStats();
        $boostedMetalProduction = $planetService->getMetalProductionPerHour();

        $this->assertGreaterThan($baseMetalProduction, $boostedMetalProduction);
    }

    /**
     * Test empire bonuses affect user across planets.
     */
    public function test_empire_bonuses_aggregation(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Unlock slot 1 and upgrade
        for ($i = 0; $i < 6; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11101);
            $this->lifeformService->upgradeBuilding($this->planet, 11102);
        }
        $this->lifeformService->upgradeTech($this->planet, 1);

        $empireBonuses = $this->lifeformService->getEmpireBonuses($this->user);
        $this->assertArrayHasKey('expedition_speed', $empireBonuses);
        $this->assertArrayHasKey('expedition_slots', $empireBonuses);
        // Tech 11201 (Émissaires intergalactiques) grants +1 expedition_slots per level (empire scope)
        $this->assertGreaterThan(0.0, $empireBonuses['expedition_slots']);
    }
}
