<?php

namespace Tests\Feature;

use OGame\Models\BattleReport;
use OGame\Models\User;
use OGame\Services\CombatStatisticsService;
use OGame\Services\HallOfFameService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for Combat Statistics Analytics Dashboard.
 */
class CombatStatisticsTest extends IsolatedAccountTestCase
{
    public function test_combat_statistics_service_aggregates_user_data_accurately(): void
    {
        $enemy = User::factory()->create();

        // 1. Battle 1: User won as attacker
        $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $enemy->id,
            attackerLostUnits: 1000,
            defenderLostUnits: 5000,
            lootMetal: 100000,
            lootCrystal: 50000,
            lootDeuterium: 20000,
            debrisMetal: 30000,
            debrisCrystal: 15000,
            result: 'attacker'
        );

        // 2. Battle 2: User lost as defender
        $this->createBattleReport(
            attackerId: $enemy->id,
            defenderId: $this->currentUserId,
            attackerLostUnits: 2000,
            defenderLostUnits: 8000,
            lootMetal: 40000,
            lootCrystal: 20000,
            lootDeuterium: 5000,
            debrisMetal: 50000,
            debrisCrystal: 25000,
            result: 'attacker'
        );

        // 3. Battle 3: Draw battle as attacker
        $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $enemy->id,
            attackerLostUnits: 3000,
            defenderLostUnits: 3000,
            lootMetal: 0,
            lootCrystal: 0,
            lootDeuterium: 0,
            debrisMetal: 10000,
            debrisCrystal: 5000,
            result: 'draw'
        );

        $statsService = resolve(CombatStatisticsService::class);
        $summary = $statsService->getUserCombatSummary($this->currentUserId);

        $this->assertEquals(3, $summary['total_battles']);
        $this->assertEquals(1, $summary['total_wins']);
        $this->assertEquals(1, $summary['total_losses']);
        $this->assertEquals(1, $summary['total_draws']);
        $this->assertEquals(33.3, $summary['win_rate']);

        // Loot
        $this->assertEquals(100000, $summary['loot_metal']);
        $this->assertEquals(50000, $summary['loot_crystal']);
        $this->assertEquals(20000, $summary['loot_deuterium']);
        $this->assertEquals(170000, $summary['loot_total']);

        // Debris
        $this->assertEquals(135000, $summary['debris_created_total']); // (30+15) + (50+25) + (10+5)
    }

    public function test_combat_statistics_page_tab_loads_and_displays_kpis(): void
    {
        $enemy = User::factory()->create();

        $report = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $enemy->id,
            attackerLostUnits: 1000000,
            defenderLostUnits: 2000000,
            lootMetal: 500000,
            lootCrystal: 250000,
            lootDeuterium: 100000,
            debrisMetal: 800000,
            debrisCrystal: 400000,
            result: 'attacker'
        );

        // Register HoF entry
        $hofService = resolve(HallOfFameService::class);
        $hofService->evaluateAndRecord($report, 'attack_solo');

        $response = $this->get('/hall-of-fame?tab=stats');
        $response->assertStatus(200);
        $response->assertSee('Combat Statistics');
        $response->assertSee('100%'); // Win rate with 1 battle won
        $response->assertSee('850,000'); // Total loot
    }

    private function createBattleReport(
        int $attackerId,
        int $defenderId,
        int $attackerLostUnits,
        int $defenderLostUnits,
        int $lootMetal,
        int $lootCrystal,
        int $lootDeuterium,
        int $debrisMetal,
        int $debrisCrystal,
        string $result
    ): BattleReport {
        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 100;
        $report->planet_position = 5;
        $report->planet_type = 1;
        $report->planet_user_id = $defenderId;
        $report->general = [
            'loss_units_attacker' => $attackerLostUnits,
            'loss_units_defender' => $defenderLostUnits,
            'result' => $result,
        ];
        $report->attacker = [
            'player_id' => $attackerId,
            'resource_loss' => $attackerLostUnits,
        ];
        $report->defender = [
            'player_id' => $defenderId,
            'resource_loss' => $defenderLostUnits,
        ];
        $report->loot = [
            'percentage' => 50,
            'metal' => $lootMetal,
            'crystal' => $lootCrystal,
            'deuterium' => $lootDeuterium,
        ];
        $report->debris = [
            'metal' => $debrisMetal,
            'crystal' => $debrisCrystal,
            'total' => $debrisMetal + $debrisCrystal,
        ];
        $report->save();

        return $report;
    }
}
