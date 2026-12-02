<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Models\BattleReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\HallOfFameService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for Galactic Hall of Fame.
 */
class HallOfFameTest extends IsolatedAccountTestCase
{
    public function test_hall_of_fame_page_loads(): void
    {
        $response = $this->get('/hall-of-fame');
        $response->assertStatus(200);
        $response->assertSee('Hall of Fame');
        $response->assertSee('Combat Statistics');
    }

    public function test_hall_of_fame_entry_qualification_and_tiers(): void
    {
        $defender = User::factory()->create();

        // 1. Battle report with 500,000 units destroyed -> Below threshold (no HoF entry)
        $subThresholdReport = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $defender->id,
            attackerLostUnits: 200000,
            defenderLostUnits: 300000,
            lootMetal: 10000,
            lootCrystal: 5000,
            lootDeuterium: 1000,
            debrisMetal: 50000,
            debrisCrystal: 25000,
            result: 'attacker'
        );

        $hofService = resolve(HallOfFameService::class);
        $entry1 = $hofService->evaluateAndRecord($subThresholdReport, 'attack_solo');
        $this->assertNull($entry1);

        // 2. Battle report with 2,500,000 units destroyed -> Tier 1 (1M+)
        $tier1Report = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $defender->id,
            attackerLostUnits: 1000000,
            defenderLostUnits: 1500000,
            lootMetal: 100000,
            lootCrystal: 50000,
            lootDeuterium: 10000,
            debrisMetal: 500000,
            debrisCrystal: 250000,
            result: 'attacker'
        );

        $entry2 = $hofService->evaluateAndRecord($tier1Report, 'attack_solo');
        $this->assertNotNull($entry2);
        $this->assertEquals(1, $entry2->tier);
        $this->assertEquals(2500000, $entry2->units_destroyed_total);
        $this->assertEquals('attack_solo', $entry2->combat_type);

        // 3. Battle report with 55,000,000 units destroyed -> Tier 3 (50M+)
        $tier3Report = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $defender->id,
            attackerLostUnits: 25000000,
            defenderLostUnits: 30000000,
            lootMetal: 5000000,
            lootCrystal: 2500000,
            lootDeuterium: 1000000,
            debrisMetal: 15000000,
            debrisCrystal: 7500000,
            result: 'attacker'
        );

        $entry3 = $hofService->evaluateAndRecord($tier3Report, 'attack_acs');
        $this->assertNotNull($entry3);
        $this->assertEquals(3, $entry3->tier);
        $this->assertEquals(55000000, $entry3->units_destroyed_total);
        $this->assertEquals('attack_acs', $entry3->combat_type);
    }

    public function test_hall_of_fame_details_view(): void
    {
        $defender = User::factory()->create();

        $report = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $defender->id,
            attackerLostUnits: 5000000,
            defenderLostUnits: 6000000,
            lootMetal: 100000,
            lootCrystal: 50000,
            lootDeuterium: 10000,
            debrisMetal: 500000,
            debrisCrystal: 250000,
            result: 'draw'
        );

        $hofService = resolve(HallOfFameService::class);
        $entry = $hofService->evaluateAndRecord($report, 'attack_solo');
        $this->assertNotNull($entry);

        $response = $this->get('/hall-of-fame/' . $entry->id);
        $response->assertStatus(200);
        $response->assertSee('Hall of Fame');
        $response->assertSee('11,000,000');
        $response->assertSee('Draw');
    }

    public function test_delete_old_messages_does_not_purge_hof_battle_reports(): void
    {
        $defender = User::factory()->create();

        $report = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $defender->id,
            attackerLostUnits: 10000000,
            defenderLostUnits: 15000000,
            lootMetal: 0,
            lootCrystal: 0,
            lootDeuterium: 0,
            debrisMetal: 0,
            debrisCrystal: 0,
            result: 'attacker'
        );
        $report->created_at = Date::now()->subDays(30);
        $report->updated_at = Date::now()->subDays(30);
        $report->save();

        $hofService = resolve(HallOfFameService::class);
        $entry = $hofService->evaluateAndRecord($report, 'attack_solo');
        $this->assertNotNull($entry);

        // Associated battle message
        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->battle_report_id = $report->id;
        $message->key = 'battle_report';
        $message->subject = 'Battle Report';
        $message->body = 'Battle Report Body';
        $message->params = [];
        $message->viewed = 0;
        $message->created_at = Date::now()->subDays(30);
        $message->updated_at = Date::now()->subDays(30);
        $message->save();

        // Non-HoF old battle report & message
        $normalReport = $this->createBattleReport(
            attackerId: $this->currentUserId,
            defenderId: $defender->id,
            attackerLostUnits: 100,
            defenderLostUnits: 200,
            lootMetal: 0,
            lootCrystal: 0,
            lootDeuterium: 0,
            debrisMetal: 0,
            debrisCrystal: 0,
            result: 'attacker'
        );
        $normalReport->created_at = Date::now()->subDays(30);
        $normalReport->updated_at = Date::now()->subDays(30);
        $normalReport->save();

        $normalMessage = new Message();
        $normalMessage->user_id = $this->currentUserId;
        $normalMessage->battle_report_id = $normalReport->id;
        $normalMessage->key = 'battle_report';
        $normalMessage->subject = 'Normal Battle Report';
        $normalMessage->body = 'Normal Battle Report Body';
        $normalMessage->params = [];
        $normalMessage->viewed = 0;
        $normalMessage->created_at = Date::now()->subDays(30);
        $normalMessage->updated_at = Date::now()->subDays(30);
        $normalMessage->save();

        // Run delete old messages command
        // @phpstan-ignore-next-line
        $this->artisan('ogamex:scheduler:delete-old-messages')->assertSuccessful();

        // Normal battle report is deleted when its inbox message is deleted,
        // but HoF-linked battle report & entry are preserved forever.
        $this->assertDatabaseMissing('messages', ['id' => $normalMessage->id]);
        $this->assertDatabaseMissing('battle_reports', ['id' => $normalReport->id]);
        $this->assertDatabaseHas('battle_reports', ['id' => $report->id]);
        $this->assertDatabaseHas('hall_of_fame_entries', ['id' => $entry->id]);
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
