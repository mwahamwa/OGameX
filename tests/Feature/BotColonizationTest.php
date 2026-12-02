<?php

namespace Tests\Feature;

use Modules\Bots\Services\BotColonizationService;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\UnitQueueService;
use Tests\IsolatedAccountTestCase;

class BotColonizationTest extends IsolatedAccountTestCase
{
    protected int $userPlanetAmount = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // Mark test user as bot
        User::where('id', $this->currentUserId)->update(['is_bot' => true]);
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    public function testFindBestAvailableCoordinate(): void
    {
        $player = $this->player();
        $colonizationService = resolve(BotColonizationService::class);

        // Research Astrophysics level 1 (allows up to 2 planets)
        $player->setResearchLevel('astrophysics', 1);

        $coordinate = $colonizationService->findBestAvailableCoordinate($player, $this->planetService, 'MINEUR', 5);

        $this->assertNotNull($coordinate);
        $this->assertInstanceOf(Coordinate::class, $coordinate);
        $this->assertGreaterThanOrEqual(1, $coordinate->galaxy);
        $this->assertGreaterThanOrEqual(1, $coordinate->system);
        $this->assertGreaterThanOrEqual(1, $coordinate->position);
        $this->assertLessThanOrEqual(15, $coordinate->position);
    }

    public function testProcessColonizationLaunchesMissionWhenColonyShipAvailable(): void
    {
        $player = $this->player();
        $colonizationService = resolve(BotColonizationService::class);

        // Set astrophysics level 1 so player can have 2 planets (homeworld + 1 colony)
        $player->setResearchLevel('astrophysics', 1);

        // Add 1 colony ship and resources on planet
        $this->planetService->addUnit('colony_ship', 1);
        $this->planetService->addResources(new Resources(50000, 50000, 50000, 0));

        // Ensure no active colonization missions initially
        FleetMission::where('user_id', $player->getId())->where('mission_type', 7)->delete();

        $colonizationService->processColonization($player, 'MINEUR');

        // Assert that a colonization mission was created
        $mission = FleetMission::where('user_id', $player->getId())
            ->where('mission_type', 7)
            ->where('processed', 0)
            ->first();

        $this->assertNotNull($mission);
        $this->assertEquals(1, $mission->colony_ship);
        $this->assertEquals($this->planetService->getPlanetCoordinates()->galaxy, $mission->galaxy_from);
    }

    public function testProcessColonizationBuildsColonyShipWhenPrerequisitesMet(): void
    {
        $player = $this->player();
        $colonizationService = resolve(BotColonizationService::class);

        // Set astrophysics level 1
        $player->setResearchLevel('astrophysics', 1);

        // Meet colony ship prerequisites: Shipyard 4, Impulse Drive 3
        $planetModel = \OGame\Models\Planet::find($this->planetService->getPlanetId());
        if ($planetModel) {
            $planetModel->shipyard = 4;
            $planetModel->save();
        }
        $this->planetService->reloadPlanet();

        $player->setResearchLevel('impulse_drive', 3);

        // Ensure 0 colony ships on planet
        $colonyShipCount = $this->planetService->getObjectAmount('colony_ship');
        if ($colonyShipCount > 0) {
            $this->planetService->removeUnit('colony_ship', $colonyShipCount);
        }

        // Add resources for colony ship: 10,000 Metal, 20,000 Crystal, 10,000 Deuterium
        $this->planetService->addResources(new Resources(100000, 100000, 100000, 0));

        $colonizationService->processColonization($player, 'MINEUR');

        // Check if colony ship was queued in unit_queue
        $unitQueue = resolve(UnitQueueService::class)->retrieveQueue($this->planetService);
        $hasColonyShipInQueue = false;
        foreach ($unitQueue->queue as $item) {
            if ($item->object->machine_name === 'colony_ship') {
                $hasColonyShipInQueue = true;
                break;
            }
        }

        $this->assertTrue($hasColonyShipInQueue, 'Colony ship should have been added to unit construction queue');
    }

    public function testProcessColonizationDoesNothingWhenMaxPlanetsReached(): void
    {
        $player = $this->player();
        $colonizationService = resolve(BotColonizationService::class);

        // Astrophysics level 0 allows only 1 planet (homeworld)
        $player->setResearchLevel('astrophysics', 0);

        // Add 1 colony ship
        $this->planetService->addUnit('colony_ship', 1);

        FleetMission::where('user_id', $player->getId())->where('mission_type', 7)->delete();

        $colonizationService->processColonization($player, 'MINEUR');

        $mission = FleetMission::where('user_id', $player->getId())
            ->where('mission_type', 7)
            ->where('processed', 0)
            ->first();

        $this->assertNull($mission, 'No colonization mission should be dispatched when max planets reached');
    }
}
