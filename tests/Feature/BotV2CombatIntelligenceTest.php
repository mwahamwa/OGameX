<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Bot Combat Intelligence v2 (Counter-Espionage & Multi-Criteria Profitability).
 */
class BotV2CombatIntelligenceTest extends IsolatedAccountTestCase
{
    public function test_counter_espionage_probe_back(): void
    {
        $attackerPlanet = $this->createForeignPlanet();
        $attackerPlayer = $attackerPlanet->getPlayer();
        $this->assertNotNull($attackerPlayer);
        $attacker = $attackerPlayer->getUser();
        $attackerCoords = $attackerPlanet->getPlanetCoordinates();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Give bot some probes & deuterium
        $this->planetAddUnit('espionage_probe', 10);
        $this->planetAddResources(new Resources(0, 0, 5000, 0));

        // Create recent espionage message
        $msg = new Message();
        $msg->user_id = $this->currentUserId;
        $msg->key = 'espionage_detected';
        $msg->subject = 'Espionage action';
        $msg->body = 'Foreign fleet detected';
        $msg->params = ['attacker_name' => $attacker->username];
        $msg->viewed = 0;
        $msg->created_at = Date::now()->subMinutes(10);
        $msg->updated_at = Date::now()->subMinutes(10);
        $msg->save();

        $combatService = resolve(BotCombatService::class);
        $combatService->processCounterEspionage($this->planetService, $playerService);

        // Verify that counter-espionage launched a spy mission towards attacker planet
        $this->assertDatabaseHas('fleet_missions', [
            'user_id' => $this->currentUserId,
            'galaxy_to' => $attackerCoords->galaxy,
            'system_to' => $attackerCoords->system,
            'position_to' => $attackerCoords->position,
            'mission_type' => 6, // Espionage
        ]);
    }

    public function test_multi_criteria_raid_profitability_prefers_inactive_targets(): void
    {
        $inactivePlanet = $this->createForeignPlanet();
        $inactivePlayer = $inactivePlanet->getPlayer();
        $this->assertNotNull($inactivePlayer);
        $inactiveUser = $inactivePlayer->getUser();
        $inactiveUser->time = (string)(time() - (86400 * 14)); // 14 days ago (inactive)
        $inactiveUser->save();
        $inactiveCoords = $inactivePlanet->getPlanetCoordinates();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);

        // Give bot cargos and deuterium
        $this->planetAddUnit('large_cargo', 20);
        $this->planetAddResources(new Resources(0, 0, 50000, 0));

        // Create espionage report for inactive target
        $report = new EspionageReport();
        $report->planet_galaxy = $inactiveCoords->galaxy;
        $report->planet_system = $inactiveCoords->system;
        $report->planet_position = $inactiveCoords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $inactiveUser->id;
        $report->resources = [
            'metal' => 100000,
            'crystal' => 50000,
            'deuterium' => 25000,
        ];
        $report->player_info = [
            'player_id' => (string) $inactiveUser->id,
            'player_name' => $inactiveUser->username,
        ];
        $report->ships = [];
        $report->defense = [];
        $report->buildings = [];
        $report->research = [];
        $report->created_at = Date::now()->subMinutes(5);
        $report->updated_at = Date::now()->subMinutes(5);
        $report->save();

        $msg = new Message();
        $msg->user_id = $this->currentUserId;
        $msg->key = 'espionage_report';
        $msg->subject = 'Espionage Report';
        $msg->body = 'Espionage Report';
        $msg->params = [];
        $msg->espionage_report_id = $report->id;
        $msg->viewed = 0;
        $msg->created_at = Date::now()->subMinutes(5);
        $msg->updated_at = Date::now()->subMinutes(5);
        $msg->save();

        $combatService = resolve(BotCombatService::class);
        $raidPlan = $combatService->evaluateRaidProfitability($playerService, $this->planetService, BotTurnService::PROFILE_RAIDER);

        $this->assertNotNull($raidPlan);
        $this->assertEquals($inactiveCoords->position, $raidPlan['coordinate']->position);
        $this->assertGreaterThan(0, $raidPlan['expected_loot']);
        $this->assertGreaterThan(0, $raidPlan['units']->getAmount());
    }
}
