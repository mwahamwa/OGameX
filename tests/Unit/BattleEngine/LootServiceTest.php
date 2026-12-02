<?php

namespace Tests\Unit\BattleEngine;

use OGame\GameMissions\BattleEngine\Services\LootService;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use Tests\UnitTestCase;

class LootServiceTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createAndSetPlanetModel([
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => 0,
        ]);
        $this->createAndSetUserTechModel([]);
    }

    public function testStandardLootRespectsUndergroundStorage(): void
    {
        $attackerPlayer = $this->createMock(PlayerService::class);
        $defenderPlanet = $this->createMock(PlanetService::class);

        // 10,000 resources of each type, with 2,000 protected by underground den/storage
        $defenderPlanet->method('getResources')->willReturn(new Resources(10000, 10000, 10000, 0));
        $defenderPlanet->method('getProtectedResources')->willReturn(new Resources(2000, 2000, 2000, 0));

        // Attacker fleet with 50,000 cargo capacity
        $largeCargo = ObjectService::getUnitObjectByMachineName('large_cargo');
        $fleet = new UnitCollection();
        $fleet->addUnit($largeCargo, 5); // 5 * 25,000 = 125,000 capacity

        $lootService = new LootService($fleet, $attackerPlayer, $defenderPlanet, 50);
        $loot = $lootService->calculateLootCapacityConstrained();

        // 50% of (10,000 - 2,000) = 4,000 each
        $this->assertEquals(4000, $loot->metal->get());
        $this->assertEquals(4000, $loot->crystal->get());
        $this->assertEquals(4000, $loot->deuterium->get());
    }

    public function testBanditLootBypassesUndergroundStorageAndTakes100Percent(): void
    {
        $attackerPlayer = $this->createMock(PlayerService::class);
        $defenderPlanet = $this->createMock(PlanetService::class);

        // 10,000 resources of each type, with 3,000 protected by underground den
        $defenderPlanet->method('getResources')->willReturn(new Resources(10000, 10000, 10000, 0));
        $defenderPlanet->method('getProtectedResources')->willReturn(new Resources(3000, 3000, 3000, 0));

        // Attacker fleet with ample cargo capacity
        $largeCargo = ObjectService::getUnitObjectByMachineName('large_cargo');
        $fleet = new UnitCollection();
        $fleet->addUnit($largeCargo, 5);

        // Against bandit: 100% loot percentage
        $lootService = new LootService($fleet, $attackerPlayer, $defenderPlanet, 100);
        $loot = $lootService->calculateLootCapacityConstrained();

        // Must loot 100% of all resources, completely bypassing protected storage
        $this->assertEquals(10000, $loot->metal->get());
        $this->assertEquals(10000, $loot->crystal->get());
        $this->assertEquals(10000, $loot->deuterium->get());
    }

    public function testDistributeLootCapacityConstraint(): void
    {
        $loot = new Resources(10000, 5000, 2000, 0); // total 17,000
        $cargoCapacity = 9000;

        $distributed = LootService::distributeLoot($loot, $cargoCapacity);

        $this->assertEquals(9000, $distributed->sum());
        $this->assertLessThanOrEqual(10000, $distributed->metal->get());
        $this->assertLessThanOrEqual(5000, $distributed->crystal->get());
        $this->assertLessThanOrEqual(2000, $distributed->deuterium->get());
    }
}
