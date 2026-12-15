<?php

namespace Tests\Feature\Lifeforms;

use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Date;
use OGame\Enums\LifeformType;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetLifeform;
use OGame\Services\LifeformService;
use Tests\AccountTestCase;

class LifeformDiscoveryTest extends AccountTestCase
{
    /**
     * Test discovery requirements: Ambassador tech required.
     *
     * @throws BindingResolutionException
     */
    public function testDiscoveryRequiresAmbassadorTech(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $target = new Coordinate(1, 2, 5);

        // Before any ambassador tech
        $canDiscover = $lifeformService->canDiscover($user, $target);
        $this->assertFalse($canDiscover['can']);

        // Set lifeform and research ambassador tech (Slot 1)
        $lifeformService->chooseSpecies($this->planetService->getPlanet(), LifeformType::HUMANS);
        // Build residential sector and food farm to unlock slot 1
        $lifeformService->upgradeBuilding($this->planetService->getPlanet(), 11101); // Housing
        $lifeformService->upgradeBuilding($this->planetService->getPlanet(), 11101);
        $lifeformService->upgradeBuilding($this->planetService->getPlanet(), 11102); // Food farm
        $lifeformService->upgradeBuilding($this->planetService->getPlanet(), 11102);
        $lifeformService->upgradeTech($this->planetService->getPlanet(), 1);

        $this->assertTrue($lifeformService->hasAmbassadorTech($user));

        $canDiscoverAfter = $lifeformService->canDiscover($user, $target);
        $this->assertTrue($canDiscoverAfter['can']);
    }

    /**
     * Test flight duration formula for lifeform discovery missions.
     */
    public function testFlightDurationFormula(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $fromCoord = $this->planetService->getPlanetCoordinates();
        $targetSameSystem = new Coordinate($fromCoord->galaxy, $fromCoord->system, ($fromCoord->position % 15) + 1);

        $duration = $lifeformService->calculateFlightDuration($this->planetService, $targetSameSystem);
        $this->assertGreaterThan(10, $duration);
    }

    /**
     * Test dispatching discovery fleet mission via AJAX endpoint and processing its arrival.
     *
     * @throws Exception
     */
    public function testDispatchDiscoveryFleetMissionAndArrival(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $planet = $this->planetService->getPlanet();
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();

        // Unlock ambassador tech
        $lifeformService->chooseSpecies($planet, LifeformType::HUMANS);
        $lifeformService->upgradeBuilding($planet, 11101);
        $lifeformService->upgradeBuilding($planet, 11101);
        $lifeformService->upgradeBuilding($planet, 11102);
        $lifeformService->upgradeBuilding($planet, 11102);
        $lifeformService->upgradeTech($planet, 1);

        // Give plenty of resources
        $planet->metal = 100_000;
        $planet->crystal = 50_000;
        $planet->deuterium = 25_000;
        $planet->save();

        $fromCoord = $this->planetService->getPlanetCoordinates();
        $targetPos = ($fromCoord->position % 15) + 1;
        $target = new Coordinate($fromCoord->galaxy, $fromCoord->system, $targetPos);

        // Send discovery via post endpoint
        $response = $this->post('/ajax/galaxy/discover', [
            '_token' => csrf_token(),
            'galaxy' => $target->galaxy,
            'system' => $target->system,
            'position' => $target->position,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['success' => true]);

        // Verify resource deduction: 5,000 M, 1,000 C, 500 D
        $planet->refresh();
        $this->assertEquals(95_000, (int) $planet->metal);
        $this->assertEquals(49_000, (int) $planet->crystal);
        $this->assertEquals(24_500, (int) $planet->deuterium);

        // Verify FleetMission was created with mission_type = 18
        $mission = FleetMission::where('user_id', $user->id)
            ->where('mission_type', 18)
            ->where('processed', 0)
            ->latest('id')
            ->first();

        $this->assertNotNull($mission);
        $this->assertEquals($target->galaxy, $mission->galaxy_to);
        $this->assertEquals($target->system, $mission->system_to);
        $this->assertEquals($target->position, $mission->position_to);

        // Immediate repeat scan should be blocked due to 7-day cooldown
        $canScanAgain = $lifeformService->canDiscover($user, $target);
        $this->assertFalse($canScanAgain['can']);

        // Fast-forward time to mission arrival and process fleet events
        $this->travelTo(Date::createFromTimestamp($mission->time_arrival + 1));
        $this->artisan('ogamex:scheduler:process-fleet-arrivals');

        // Verify mission is processed
        $mission->refresh();
        $this->assertEquals(1, $mission->processed);

        // Verify an expedition message was delivered in inbox
        $messageCount = Message::where('user_id', $user->id)
            ->whereIn('key', [
                'lifeform_discovery_artifacts',
                'lifeform_discovery_species_unlocked',
                'lifeform_discovery_xp_gain',
                'lifeform_discovery_nothing',
            ])
            ->count();

        $this->assertGreaterThanOrEqual(1, $messageCount);
    }

    /**
     * Regression: Intergalactic Envoys (tech ID 11201) speeds up discovery flights, and
     * getEmpireBonuses() performs zero lazy INSERTs for planets without lifeforms.
     */
    public function testIntergalacticEnvoysSpeedsUpDiscoveryAndEmpireBonusesAvoidsInserts(): void
    {
        $lifeformService = resolve(LifeformService::class);
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();
        $planet = $this->planetService->getPlanet();

        // Ensure no PlanetLifeform row exists for this planet, then call getEmpireBonuses()
        PlanetLifeform::where('planet_id', $planet->id)->delete();
        LifeformService::clearCache();

        $lifeformService->getEmpireBonuses($user);
        $this->assertSame(0, PlanetLifeform::where('planet_id', $planet->id)->count(), 'getEmpireBonuses must never lazy-insert PlanetLifeform rows');

        // Compare flight duration with Envoys level 0 vs level 20
        $fromCoord = $this->planetService->getPlanetCoordinates();
        $farTarget = new Coordinate($fromCoord->galaxy + 1, $fromCoord->system, $fromCoord->position);

        $durationLvl0 = $lifeformService->calculateFlightDuration($this->planetService, $farTarget);

        PlanetLifeform::updateOrCreate(
            ['planet_id' => $planet->id],
            [
                'lifeform_type' => LifeformType::HUMANS->value,
                'population' => 1000,
                'food' => 1000,
                'buildings' => [],
                'techs' => [1 => ['tech_id' => 11201, 'level' => 20]],
            ]
        );
        LifeformService::clearCache();

        $durationLvl20 = $lifeformService->calculateFlightDuration($this->planetService, $farTarget);
        $this->assertLessThan($durationLvl0, $durationLvl20, 'Intergalactic Envoys (11201) must reduce lifeform discovery flight duration');
    }
}
