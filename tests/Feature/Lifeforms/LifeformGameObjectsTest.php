<?php

namespace Tests\Feature\Lifeforms;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use OGame\Enums\LifeformType;
use OGame\Models\Planet;
use OGame\Models\PlanetLifeform;
use OGame\Models\User;
use OGame\Services\ObjectService;
use Tests\TestCase;

class LifeformGameObjectsTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Test that all 48 lifeform buildings are properly registered in ObjectService.
     */
    public function test_lifeform_buildings_registration(): void
    {
        $buildings = ObjectService::getLifeformBuildingObjects();
        $this->assertCount(48, $buildings);

        foreach ([LifeformType::HUMANS, LifeformType::ROCKTAL, LifeformType::MECHAS, LifeformType::KAELESH] as $species) {
            $speciesBuildings = ObjectService::getLifeformBuildingObjectsByType($species);
            $this->assertCount(12, $speciesBuildings, "Species {$species->getName()} must have exactly 12 buildings.");

            // Verify slots 1-12 are distinct and ordered
            $slots = array_map(fn ($b) => $b->slot_index, $speciesBuildings);
            $this->assertEquals(range(1, 12), $slots);
        }
    }

    /**
     * Test that all 72 lifeform technologies are properly registered in ObjectService.
     */
    public function test_lifeform_techs_registration(): void
    {
        $techs = ObjectService::getLifeformTechObjects();
        $this->assertCount(72, $techs);

        foreach ([LifeformType::HUMANS, LifeformType::ROCKTAL, LifeformType::MECHAS, LifeformType::KAELESH] as $species) {
            $speciesTechs = ObjectService::getLifeformTechObjectsByType($species);
            $this->assertCount(18, $speciesTechs, "Species {$species->getName()} must have exactly 18 technologies.");

            // Verify slots 1-18 exist
            for ($slot = 1; $slot <= 18; $slot++) {
                $tech = ObjectService::getLifeformTechObjectBySlot($species, $slot);
                $this->assertNotNull($tech, "Missing tech slot {$slot} for {$species->getName()}.");
                $this->assertEquals($species, $tech->lifeform_type);
            }
        }

        // Verify tier distribution per the JSON master: T1(6) + T2(6) + T3(6) per species = 24 each for T1/T2/T3, 0 for T4
        $this->assertCount(24, ObjectService::getLifeformTechObjectsByTier(1));
        $this->assertCount(24, ObjectService::getLifeformTechObjectsByTier(2));
        $this->assertCount(24, ObjectService::getLifeformTechObjectsByTier(3));
        $this->assertCount(0, ObjectService::getLifeformTechObjectsByTier(4));
    }

    /**
     * Test creating and persisting PlanetLifeform with model relationships.
     */
    public function test_planet_lifeform_persistence_and_relationships(): void
    {
        $user = User::factory()->create();
        $planet = Planet::factory()->create([
            'user_id' => $user->id,
            'galaxy' => 1,
            'system' => 1,
            'planet' => 1,
        ]);

        $lifeform = new PlanetLifeform();
        $lifeform->planet_id = $planet->id;
        $lifeform->lifeform_type = LifeformType::ROCKTAL;
        $lifeform->population = 500000;
        $lifeform->food = 120000;
        $lifeform->experience_points = 1500;
        $lifeform->buildings = [11201 => 10, 11202 => 8];
        $lifeform->techs = [1 => ['tech_id' => 12201, 'level' => 3]];
        $lifeform->save();

        $reloaded = PlanetLifeform::where('planet_id', $planet->id)->first();
        $this->assertNotNull($reloaded);
        $this->assertEquals(LifeformType::ROCKTAL, $reloaded->lifeform_type);
        $this->assertEquals(500000, $reloaded->population);
        $this->assertEquals(120000, $reloaded->food);
        $this->assertEquals(10, $reloaded->buildings[11201] ?? null);
        $this->assertEquals(12201, $reloaded->techs[1]['tech_id'] ?? null);

        // Verify planet relation
        $this->assertEquals($planet->id, $reloaded->planet->id);
        $this->assertNotNull($planet->lifeform);
        $this->assertEquals($reloaded->id, $planet->lifeform->id);
    }
}
