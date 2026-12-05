<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use Modules\Bots\Services\BotMoonService;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\JumpGateService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for advanced Sensor Phalanx scans
 * and Jump Gate fleet transfers for bots.
 */
class BotPhalanxAndJumpGateTest extends IsolatedAccountTestCase
{
    /**
     * Tests that a bot transfers ships from a secondary moon to its primary moon via Jump Gate.
     *
     * @throws BindingResolutionException
     */
    public function testBotTransfersShipsViaJumpGate(): void
    {
        $botMoonService = app(BotMoonService::class);
        $jumpGateService = app(JumpGateService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // 1. Create primary moon (Moon A - higher shipyard level)
        $moonA = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $jumpGateObj = ObjectService::getObjectByMachineName('jump_gate');
        $shipyardObj = ObjectService::getObjectByMachineName('shipyard');
        $moonA->setObjectLevel($jumpGateObj->id, 1);
        $moonA->setObjectLevel($shipyardObj->id, 5);

        // 2. Create a second colony with a moon (Moon B - secondary moon holding ships)
        $coordsA = $this->planetService->getPlanetCoordinates();
        $targetPos = $coordsA->position === 1 ? 2 : 1;

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $colony = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $player,
            new Coordinate($coordsA->galaxy, $coordsA->system, $targetPos)
        );
        $moonB = $planetServiceFactory->createMoonForPlanet($colony, 2000000, 20);
        $moonB->setObjectLevel($jumpGateObj->id, 1);
        $moonB->setObjectLevel($shipyardObj->id, 1);

        // Add ships on Moon B
        $moonB->addUnit('cruiser', 10, false);
        $moonB->addUnit('battle_ship', 5, false);
        $moonB->save();

        $this->assertEquals(10, $moonB->getObjectAmount('cruiser'));
        $this->assertEquals(5, $moonB->getObjectAmount('battle_ship'));
        $this->assertEquals(0, $moonA->getObjectAmount('cruiser'));
        $this->assertEquals(0, $moonA->getObjectAmount('battle_ship'));

        // Reload player to load all moons
        $player->load($this->currentUserId);

        // Execute Jump Gate transfer
        $botMoonService->processBotJumpGateTransfers($player, 'RAIDEUR');

        // Reload moons
        $moonA->reloadPlanet();
        $moonB->reloadPlanet();

        // Verify ships were transferred to the primary moon
        $this->assertEquals(10, $moonA->getObjectAmount('cruiser'), 'Les croiseurs doivent avoir sauté vers la lune principale.');
        $this->assertEquals(5, $moonA->getObjectAmount('battle_ship'), 'Les vaisseaux de bataille doivent avoir sauté vers la lune principale.');
        $this->assertEquals(0, $moonB->getObjectAmount('cruiser'), 'La lune secondaire ne doit plus avoir les croiseurs transférés.');
        $this->assertEquals(0, $moonB->getObjectAmount('battle_ship'), 'La lune secondaire ne doit plus avoir les vaisseaux de bataille.');

        // Verify both moons are now on cooldown
        $this->assertTrue($jumpGateService->isOnCooldown($moonA), 'La lune principale doit être en cooldown.');
        $this->assertTrue($jumpGateService->isOnCooldown($moonB), 'La lune secondaire doit être en cooldown.');
    }

    /**
     * Tests that a bot scans an enemy planet with Sensor Phalanx and deducts 5,000 deuterium.
     *
     * @throws BindingResolutionException
     */
    public function testBotScansEnemyPlanetWithPhalanx(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);

        // Create a bot moon with level 3 Sensor Phalanx (range = 3^2 - 1 = 8 systems)
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $phalanxObj = ObjectService::getObjectByMachineName('sensor_phalanx');
        $moon->setObjectLevel($phalanxObj->id, 3);
        $moon->addResources(new Resources(0, 0, 5000, 0)); // 5k deut (allows one 5k scan)

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Create an enemy player with a planet in the same system
        $enemyUser = User::factory()->create([
            'username' => 'TargetEnemyPhalanx_' . uniqid(),
            'is_bot' => false,
        ]);

        /** @var PlayerService $enemyPlayer */
        $enemyPlayer = app(PlayerService::class);
        $enemyPlayer->load($enemyUser->id);

        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 1 ? 2 : 1;
        $enemyPlanet = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $enemyPlayer,
            new Coordinate($coords->galaxy, $coords->system, $targetPos)
        );

        $initialDeut = $moon->deuterium()->get();
        $this->assertEquals(5000, $initialDeut);

        // Run phalanx scan
        $botMoonService->processBotPhalanxScans($player, 'RAIDEUR');

        $moon->reloadPlanet();
        $finalDeut = $moon->deuterium()->get();

        // 1 scan was performed (5,000 deuterium deducted)
        $this->assertEquals(5000, $initialDeut - $finalDeut, '5000 deutérium doivent être consommés par le scan de phalange.');
        $this->assertEquals(0, $finalDeut, 'Le deutérium restant sur la lune doit être 0.');
    }

    /**
     * Tests that detecting a cargo-laden enemy fleet via phalanx triggers an opportunistic bot attack.
     *
     * @throws BindingResolutionException
     */
    public function testBotLaunchesOpportunityAttackUponPhalanxDetection(): void
    {
        $botMoonService = app(BotMoonService::class);
        $planetServiceFactory = app(PlanetServiceFactory::class);
        $fleetMissionService = app(FleetMissionService::class);

        // 1. Bot moon with Sensor Phalanx
        $moon = $planetServiceFactory->createMoonForPlanet($this->planetService, 2000000, 20);
        $phalanxObj = ObjectService::getObjectByMachineName('sensor_phalanx');
        $moon->setObjectLevel($phalanxObj->id, 3);
        $moon->addResources(new Resources(0, 0, 10000, 0));

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // 2. Equip bot planet with attack fleet and fuel resources
        $this->planetAddUnit('battle_ship', 5);
        $this->planetAddUnit('cruiser', 5);
        $this->planetAddUnit('large_cargo', 10);
        $this->planetAddResources(new Resources(100000, 100000, 100000, 0));

        // 3. Create enemy player and planet
        $enemyUser = User::factory()->create([
            'username' => 'LoadedEnemy_' . uniqid(),
            'is_bot' => false,
        ]);
        /** @var PlayerService $enemyPlayer */
        $enemyPlayer = app(PlayerService::class);
        $enemyPlayer->load($enemyUser->id);

        $coords = $this->planetService->getPlanetCoordinates();
        $targetPos = $coords->position === 1 ? 2 : 1;
        $enemyPlanet = $planetServiceFactory->createAdditionalPlanetForPlayer(
            $enemyPlayer,
            new Coordinate($coords->galaxy, $coords->system, $targetPos)
        );

        // 4. Create incoming cargo mission toward the enemy planet
        $this->planetAddUnit('large_cargo', 10);
        $enemyUnits = new UnitCollection();
        $enemyUnits->addUnit(ObjectService::getUnitObjectByMachineName('large_cargo'), 10);

        $fleetMissionService->createNewFromPlanet(
            planet: $this->planetService,
            targetCoordinate: $enemyPlanet->getPlanetCoordinates(),
            targetType: PlanetType::Planet,
            missionType: 3, // Transport
            units: $enemyUnits,
            resources: new Resources(50000, 50000, 50000, 0),
            speedPercent: 10.0,
            holdingHours: 0,
            parent_id: 0,
            retreatAfterDefenderRetreat: false
        );

        // 5. Run bot phalanx scan
        $botMoonService->processBotPhalanxScans($player, 'RAIDEUR');

        // 6. Verify an attack mission (Mission 1) was launched by the bot toward the target planet
        $attackMission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 1)
            ->where('galaxy_to', $enemyPlanet->getPlanetCoordinates()->galaxy)
            ->where('system_to', $enemyPlanet->getPlanetCoordinates()->system)
            ->where('position_to', $enemyPlanet->getPlanetCoordinates()->position)
            ->first();

        $this->assertNotNull($attackMission, 'Le bot doit lancer une attaque opportuniste suite à la détection via phalange.');
        $this->assertGreaterThan(0, $attackMission->battle_ship);
    }
}
