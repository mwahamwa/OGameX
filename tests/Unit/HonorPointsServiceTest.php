<?php

namespace Tests\Unit;

use OGame\Models\User;
use OGame\Services\HonorPointsService;
use OGame\Services\PlayerService;
use Tests\TestCase;

class HonorPointsServiceTest extends TestCase
{
    private HonorPointsService $honorPointsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->honorPointsService = new HonorPointsService();
    }

    public function testHonorPointsFormulaCalculation(): void
    {
        $attacker = $this->createMock(PlayerService::class);
        $defender = $this->createMock(PlayerService::class);

        $attackerUser = new User();
        $attackerUser->id = 1;
        $defenderUser = new User();
        $defenderUser->id = 2;

        $attacker->method('getUser')->willReturn($attackerUser);
        $defender->method('getUser')->willReturn($defenderUser);
        $defender->method('isInactive')->willReturn(false);
        $defender->method('isOutlaw')->willReturn(true); // Always honorable

        // Test with 1,000 resources lost => (1000/1000)^0.9 = 1^0.9 = 1 HP
        $result = $this->honorPointsService->calculateBattleHonorPoints($attacker, $defender, 1000, 1000);
        $this->assertEquals(1, $result['attacker']);
        $this->assertEquals(1, $result['defender']);

        // Test with 10,000 resources lost => (10)^0.9 ≈ 7.943 => 8 HP
        $result = $this->honorPointsService->calculateBattleHonorPoints($attacker, $defender, 10000, 10000);
        $this->assertEquals(8, $result['attacker']);
        $this->assertEquals(8, $result['defender']);

        // Test with 1,000,000 resources lost => (1000)^0.9 ≈ 501.187 => 501 HP
        $result = $this->honorPointsService->calculateBattleHonorPoints($attacker, $defender, 1000000, 1000000);
        $this->assertEquals(501, $result['attacker']);
        $this->assertEquals(501, $result['defender']);
    }

    public function testDishonorableCombatDeductsAttackerPoints(): void
    {
        $attacker = $this->createMock(PlayerService::class);
        $defender = $this->createMock(PlayerService::class);

        $attackerUser = new User();
        $attackerUser->id = 1;
        $defenderUser = new User();
        $defenderUser->id = 2;

        $attacker->method('getUser')->willReturn($attackerUser);
        $defender->method('getUser')->willReturn($defenderUser);
        $defender->method('isInactive')->willReturn(false);
        $defender->method('isOutlaw')->willReturn(false);
        $defender->method('getMilitaryRank')->willReturn(150);

        // Attacker has 10,000 military score, defender has only 2,000 (< 50%) -> Dishonorable!
        $attacker->method('getMilitaryScore')->willReturn(10000);
        $defender->method('getMilitaryScore')->willReturn(2000);

        $this->assertFalse($this->honorPointsService->isHonorableCombat($attacker, $defender));

        // Defender loses 10,000 resources (8 HP) -> Attacker loses 8 HP, Defender gains HP for attacker losses
        $result = $this->honorPointsService->calculateBattleHonorPoints($attacker, $defender, 5000, 10000);
        $this->assertEquals(-8, $result['attacker']);
        $this->assertGreaterThan(0, $result['defender']);
    }

    public function testNeutralCombatGivesZeroHonorPoints(): void
    {
        $attacker = $this->createMock(PlayerService::class);
        $defender = $this->createMock(PlayerService::class);

        $attackerUser = new User();
        $attackerUser->id = 1;
        $defenderUser = new User();
        $defenderUser->id = 2;

        $attacker->method('getUser')->willReturn($attackerUser);
        $defender->method('getUser')->willReturn($defenderUser);
        $defender->method('isInactive')->willReturn(true); // Inactive target

        $this->assertTrue($this->honorPointsService->isNeutralCombat($attacker, $defender));

        $result = $this->honorPointsService->calculateBattleHonorPoints($attacker, $defender, 50000, 50000);
        $this->assertEquals(0, $result['attacker']);
        $this->assertEquals(0, $result['defender']);
    }

    public function testGetLootPercentage(): void
    {
        $attacker = $this->createMock(PlayerService::class);
        $defender = $this->createMock(PlayerService::class);

        $attackerUser = new User();
        $attackerUser->id = 1;
        $defenderUser = new User();
        $defenderUser->id = 2;

        $attacker->method('getUser')->willReturn($attackerUser);
        $defender->method('getUser')->willReturn($defenderUser);
        $defender->method('isInactive')->willReturn(false);

        // Standard target
        $defender->method('isOutlaw')->willReturn(false);
        $this->assertEquals(50, $this->honorPointsService->getLootPercentage($attacker, $defender));

        // Bandit target -> 100%
        $banditDefender = $this->createMock(PlayerService::class);
        $banditDefender->method('getUser')->willReturn($defenderUser);
        $banditDefender->method('isInactive')->willReturn(false);
        $banditDefender->method('isOutlaw')->willReturn(true);
        $this->assertEquals(100, $this->honorPointsService->getLootPercentage($attacker, $banditDefender));
    }

    public function testGetHonorRankId(): void
    {
        // Positive ranks
        $this->assertEquals('rank_starlord', $this->honorPointsService->getHonorRankId(500, null));
        $this->assertEquals('rank_emperor', $this->honorPointsService->getHonorRankId(2500, null));
        $this->assertEquals('rank_grand_emperor', $this->honorPointsService->getHonorRankId(15000, 1));

        // Neutral
        $this->assertNull($this->honorPointsService->getHonorRankId(0, null));
        $this->assertNull($this->honorPointsService->getHonorRankId(499, null));
        $this->assertNull($this->honorPointsService->getHonorRankId(-499, null));

        // Negative ranks
        $this->assertEquals('rank_bandit', $this->honorPointsService->getHonorRankId(-500, null));
        $this->assertEquals('rank_bandit_lord', $this->honorPointsService->getHonorRankId(-2500, null));
        $this->assertEquals('rank_bandit_king', $this->honorPointsService->getHonorRankId(-15000, null));
    }

    public function testGetHonorRankCssClass(): void
    {
        $this->assertEquals('rank_bandit1', $this->honorPointsService->getHonorRankCssClass('rank_bandit'));
        $this->assertEquals('rank_bandit2', $this->honorPointsService->getHonorRankCssClass('rank_bandit_lord'));
        $this->assertEquals('rank_bandit3', $this->honorPointsService->getHonorRankCssClass('rank_bandit_king'));
        $this->assertEquals('rank_starlord1', $this->honorPointsService->getHonorRankCssClass('rank_starlord'));
        $this->assertEquals('rank_starlord2', $this->honorPointsService->getHonorRankCssClass('rank_emperor'));
        $this->assertEquals('rank_starlord3', $this->honorPointsService->getHonorRankCssClass('rank_grand_emperor'));
        $this->assertNull($this->honorPointsService->getHonorRankCssClass(null));
        $this->assertNull($this->honorPointsService->getHonorRankCssClass('unknown_rank'));
    }

    public function testGetHonorRankTitle(): void
    {
        $this->assertEquals('Bandit', $this->honorPointsService->getHonorRankTitle('rank_bandit'));
        $this->assertEquals('Bandit Lord', $this->honorPointsService->getHonorRankTitle('rank_bandit_lord'));
        $this->assertEquals('Bandit King', $this->honorPointsService->getHonorRankTitle('rank_bandit_king'));
        $this->assertEquals('Star Lord', $this->honorPointsService->getHonorRankTitle('rank_starlord'));
        $this->assertEquals('Emperor', $this->honorPointsService->getHonorRankTitle('rank_emperor'));
        $this->assertEquals('Grand Emperor', $this->honorPointsService->getHonorRankTitle('rank_grand_emperor'));
        $this->assertNull($this->honorPointsService->getHonorRankTitle(null));
        $this->assertNull($this->honorPointsService->getHonorRankTitle('unknown_rank'));
    }
}
