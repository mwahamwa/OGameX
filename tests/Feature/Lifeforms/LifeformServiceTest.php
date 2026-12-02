<?php

namespace Tests\Feature\Lifeforms;

use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OGame\Enums\LifeformType;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\LifeformService;
use Tests\TestCase;

class LifeformServiceTest extends TestCase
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
        ]);
    }

    /**
     * Test selecting a species initializes the lifeform state properly.
     */
    public function test_choose_species(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);
        $lifeform = $this->lifeformService->getLifeform($this->planet);

        $this->assertEquals(LifeformType::HUMANS, $lifeform->lifeform_type);
        $this->assertEquals(0, $lifeform->population);
        $this->assertEquals(0, $lifeform->food);
    }

    /**
     * Test upgrading buildings and population/food dynamic calculation.
     */
    public function test_building_upgrades_and_population_calculation(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Upgrade Residential Sector (11101) to level 5
        for ($i = 0; $i < 5; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11101);
        }
        $this->assertEquals(5, $this->lifeformService->getBuildingLevel($this->planet, 11101));

        // Without food, population stays 0
        $lifeform = $this->lifeformService->getLifeform($this->planet);
        $this->assertEquals(0, $lifeform->population);

        // Upgrade Biosphere Farm (11102) to level 5
        for ($i = 0; $i < 5; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11102);
        }
        $this->assertEquals(5, $this->lifeformService->getBuildingLevel($this->planet, 11102));

        $lifeform = $this->lifeformService->getLifeform($this->planet);
        $this->assertGreaterThan(200_000, $lifeform->population);
        $this->assertGreaterThan(0, $lifeform->food);
    }

    /**
     * Test unlocking slots and upgrading technologies.
     */
    public function test_tech_unlock_and_upgrade(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Upgrade housing and food — slot 1 requires only 100 T1 pop (JSON master threshold)
        for ($i = 0; $i < 6; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11101);
            $this->lifeformService->upgradeBuilding($this->planet, 11102);
        }

        $this->assertTrue($this->lifeformService->isSlotUnlocked($this->planet, 1));
        // Slot 18 (500M T3 pop) should still be locked
        $this->assertFalse($this->lifeformService->isSlotUnlocked($this->planet, 18));

        // Upgrade slot 1 tech (11201: Émissaires intergalactiques — gives expedition_slots)
        $this->lifeformService->upgradeTech($this->planet, 1);
        $info = $this->lifeformService->getTechSlotInfo($this->planet, 1);
        $this->assertEquals(1, $info['level']);
        $this->assertEquals(11201, $info['tech_id']);

        // Check empire bonuses: 11201 grants +1 expedition_slots per level
        $empireBonuses = $this->lifeformService->getEmpireBonuses($this->user);
        $this->assertGreaterThan(0.0, $empireBonuses['expedition_slots']);
    }

    /**
     * Test upgrading a locked slot throws exception.
     */
    public function test_upgrade_locked_slot_fails(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        $this->expectException(Exception::class);
        $this->lifeformService->upgradeTech($this->planet, 18);
    }
}
