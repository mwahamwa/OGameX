<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Modules\Bots\Services\BotMoonService;
use Modules\Bots\Services\BotTurnService;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BuildingQueue;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for bot moon infrastructure and moon destruction missions.
 */
class BotMoonAndDestructionTest extends IsolatedAccountTestCase
{
    /**
     * Tests that a bot prioritizes building a Lunar Base when free moon fields are low.
     *
     * @throws BindingResolutionException
     */
    public function testBotBuildsMoonBaseWhenFieldsAreLow(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // Create a moon for the active planet
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Give resources to the moon
        $moon->addResources(new Resources(100000, 100000, 100000, 0));

        // Run moon infrastructure manager
        $botMoonService->processMoonInfrastructure($player, 'MINEUR');

        // Verify Lunar Base was queued
        $moonBaseObj = ObjectService::getObjectByMachineName('lunar_base');
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())
            ->where('object_id', $moonBaseObj->id)
            ->first();

        $this->assertNotNull($queueItem, 'La base lunaire doit être construite en priorité.');
    }

    /**
     * Tests that a bot develops moon facilities (Robotics Factory, Sensor Phalanx) when fields are available.
     *
     * @throws BindingResolutionException
     */
    public function testBotBuildsRobotFactoryAndPhalanx(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // Create a moon
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Grant Lunar Base levels for available fields
        $moonBaseObj = ObjectService::getObjectByMachineName('lunar_base');
        $moon->setObjectLevel($moonBaseObj->id, 3);
        $moon->addResources(new Resources(200000, 200000, 200000, 0));

        $botMoonService->processMoonInfrastructure($player, 'RAIDEUR');

        // Verify a facility (robot_factory or sensor_phalanx) was queued
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())->first();
        $this->assertNotNull($queueItem, 'Une installation lunaire doit être mise en construction.');
    }

    /**
     * Tests that a raider bot with a Deathstar launches a Moon Destruction mission against an enemy moon.
     *
     * @throws BindingResolutionException
     */
    public function testBotLaunchesMoonDestructionMissionWithDeathstar(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 1 ? 2 : 1;

        $enemyUser = User::factory()->create([
            'username' => 'TargetEnemy_' . uniqid(),
            'is_bot' => false,
        ]);

        /** @var PlayerService $enemyPlayer */
        $enemyPlayer = app(PlayerService::class);
        $enemyPlayer->load($enemyUser->id);

        $enemyPlanet = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $enemyPlayer,
            new Coordinate($coords->galaxy, $coords->system, $targetPos)
        );

        $planetServiceFactory->createMoonForPlanet($enemyPlanet, 2000000, 20);

        // Add Deathstars and deuterium on bot planet
        $this->planetAddUnit('deathstar', 2);
        $this->planetAddResources(new Resources(0, 0, 100000, 0));

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Trigger moon destruction
        $botMoonService->processMoonDestruction($player, 'RAIDEUR');

        // Verify destruction mission (Type 9)
        $destructionMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 9)
            ->first();

        $this->assertNotNull($destructionMission, 'La mission de destruction de lune doit être lancée.');
        $this->assertGreaterThanOrEqual(1, $destructionMission->deathstar);
    }

    /**
     * Tests full moon lifecycle integration inside BotTurnService.
     *
     * @throws BindingResolutionException
     */
    public function testBotTurnExecutesMoonManagement(): void
    {
        $botTurnService = app(BotTurnService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        $botUser = User::find($this->currentUserId);
        $this->assertNotNull($botUser);
        $botUser->is_bot = true;
        $botUser->save();

        // Create a moon with resources
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $moon->addResources(new Resources(100000, 100000, 100000, 0));

        // Execute full bot turn
        $botTurnService->processBotTurn($this->currentUserId, null, true);

        // Verify a construction was started on the moon
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())->first();
        $this->assertNotNull($queueItem, 'Le tour de bot doit gérer et développer la lune.');
    }

    /**
     * Verifies that a moon with Robotics Factory lv.4 and no Lunar Base queues Lunar Base without throwing BOT_MOON_BUILD_ERROR.
     */
    public function testBotBuildsLunarBaseInsteadOfThrowingRequirementsErrorWhenMoonHasRobotsWithoutLunarBase(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $robotObj = ObjectService::getObjectByMachineName('robot_factory');
        Planet::where('id', $moon->getPlanetId())->update(['field_max' => 6]);
        $moon = $planetServiceFactory->make($moon->getPlanetId(), true);
        $this->assertNotNull($moon);
        $moon->setObjectLevel($robotObj->id, 4);
        $moon->addResources(new Resources(200000, 200000, 200000, 0));

        $moonErrors = [];
        Log::listen(function (MessageLogged $event) use (&$moonErrors): void {
            if (str_contains($event->message, 'BOT_MOON_BUILD_ERROR')) {
                $moonErrors[] = $event->message;
            }
        });

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $botMoonService->processMoonInfrastructure($player, 'RAIDEUR');

        $this->assertSame([], $moonErrors);

        $moonBaseObj = ObjectService::getObjectByMachineName('lunar_base');
        $queueItem = BuildingQueue::where('planet_id', $moon->getPlanetId())
            ->where('object_id', $moonBaseObj->id)
            ->first();
        $this->assertNotNull($queueItem, 'La Base lunaire doit être choisie avant la Phalange lorsque lunar_base == 0.');
    }
}
