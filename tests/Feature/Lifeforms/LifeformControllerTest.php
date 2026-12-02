<?php

namespace Tests\Feature\Lifeforms;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use OGame\Enums\LifeformType;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\LifeformService;
use Tests\TestCase;

class LifeformControllerTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;
    private Planet $planet;
    private LifeformService $lifeformService;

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
            'metal' => 100_000,
            'crystal' => 50_000,
            'deuterium' => 20_000,
        ]);
        $this->actingAs($this->user);
    }

    /**
     * Test GET /lifeforms overview page.
     */
    public function test_lifeforms_overview_page(): void
    {
        $response = $this->get(route('lifeforms.index'));
        $response->assertStatus(200);
        $response->assertSee(__('t_lifeforms.title'));
        $response->assertSee(__('t_lifeforms.species.humans'));
    }

    /**
     * Test POST /lifeforms/choose-race selects race.
     */
    public function test_choose_race(): void
    {
        $response = $this->post(route('lifeforms.choose-race'), [
            'species' => LifeformType::HUMANS->value,
        ]);

        $response->assertRedirect(route('lifeforms.index'));

        $lifeform = $this->lifeformService->getLifeform($this->planet);
        $this->assertEquals(LifeformType::HUMANS, $lifeform->lifeform_type);
    }

    /**
     * Test GET /lifeforms/buildings view.
     */
    public function test_lifeform_buildings_page(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        $response = $this->get(route('lifeforms.buildings'));
        $response->assertStatus(200);
        $response->assertSee(__('t_lifeforms.buildings.residential_sector'));
        $response->assertSee(__('t_lifeforms.buildings.biosphere_farm'));
    }

    /**
     * Test POST /lifeforms/buildings/build upgrades building.
     */
    public function test_build_lifeform_building(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        $response = $this->post(route('lifeforms.buildings.build'), [
            'building_id' => 11101,
        ]);

        $response->assertRedirect();
        $this->assertEquals(1, $this->lifeformService->getBuildingLevel($this->planet, 11101));
    }

    /**
     * Test POST /lifeforms/buildings/build via AJAX with amount = 5.
     */
    public function test_build_lifeform_building_multi_levels_via_ajax(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        $response = $this->postJson(route('lifeforms.buildings.build'), [
            'technologyId' => 11101,
            'amount' => 5,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'success' => true,
            'level' => 5,
        ]);
        $response->assertJsonStructure(['newAjaxToken']);
        $this->assertEquals(5, $this->lifeformService->getBuildingLevel($this->planet, 11101));
    }

    /**
     * Test GET /lifeforms/research view.
     */
    public function test_lifeform_research_page(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Upgrade housing & farm so slot 1 is unlocked
        for ($i = 0; $i < 6; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11101);
            $this->lifeformService->upgradeBuilding($this->planet, 11102);
        }

        $response = $this->get(route('lifeforms.research'));
        $response->assertStatus(200);
        $response->assertSee(__('t_lifeforms.research.intergalactic_envoys.title'));
    }

    /**
     * Test POST /lifeforms/research/upgrade upgrades unlocked tech.
     */
    public function test_upgrade_lifeform_tech(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Upgrade housing & farm to unlock slot 1
        for ($i = 0; $i < 6; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11101);
            $this->lifeformService->upgradeBuilding($this->planet, 11102);
        }

        $response = $this->post(route('lifeforms.research.upgrade'), [
            'slot_index' => 1,
        ]);

        $response->assertRedirect();
        $info = $this->lifeformService->getTechSlotInfo($this->planet, 1);
        $this->assertEquals(1, $info['level']);
    }

    /**
     * Test POST /lifeforms/research/upgrade via AJAX with amount = 5.
     */
    public function test_upgrade_lifeform_tech_multi_levels_via_ajax(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Upgrade housing & farm to unlock slot 1
        for ($i = 0; $i < 6; $i++) {
            $this->lifeformService->upgradeBuilding($this->planet, 11101);
            $this->lifeformService->upgradeBuilding($this->planet, 11102);
        }

        $this->planet->metal = 10_000_000;
        $this->planet->crystal = 5_000_000;
        $this->planet->deuterium = 2_000_000;
        $this->planet->save();

        $response = $this->postJson(route('lifeforms.research.upgrade'), [
            'slot_index' => 1,
            'amount' => 5,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'success' => true,
            'level' => 5,
            'slot' => 1,
        ]);
        $response->assertJsonStructure(['newAjaxToken']);
        $info = $this->lifeformService->getTechSlotInfo($this->planet, 1);
        $this->assertEquals(5, $info['level']);
    }

    /**
     * Test GET /ajax/techtree for lifeform objects across all tabs.
     */
    public function test_techtree_ajax_for_lifeforms(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // Building without requirements (11101)
        foreach ([1, 2, 3, 4] as $tab) {
            $response = $this->get(route('techtree.ajax', ['tab' => $tab, 'object_id' => 11101]));
            $response->assertStatus(200);
        }

        // Building with requirements (11103 - Centre de recherche requires 11101)
        foreach ([1, 2, 3, 4] as $tab) {
            $response = $this->get(route('techtree.ajax', ['tab' => $tab, 'object_id' => 11103]));
            $response->assertStatus(200);
        }

        // Lifeform tech (11201 - Émissaires intergalactiques)
        foreach ([1, 2, 3, 4] as $tab) {
            $response = $this->get(route('techtree.ajax', ['tab' => $tab, 'object_id' => 11201]));
            $response->assertStatus(200);
        }
    }

    /**
     * Test POST /lifeforms/buildings/ajax returns details for ALL 12 buildings.
     */
    public function test_buildings_ajax_all_buildings(): void
    {
        $this->lifeformService->chooseSpecies($this->planet, LifeformType::HUMANS);

        // All human buildings 11101 to 11112
        for ($buildingId = 11101; $buildingId <= 11112; $buildingId++) {
            $response = $this->postJson(route('lifeforms.buildings.ajax'), [
                'technology' => $buildingId,
            ]);

            $response->assertStatus(200);
            $response->assertJsonStructure([
                'target',
                'content' => ['technologydetails'],
                'newAjaxToken',
            ]);
        }
    }
}
