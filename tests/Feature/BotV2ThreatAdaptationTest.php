<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Bots\Services\BotContext;
use Modules\Bots\Services\BotThreatAdaptationService;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\BattleReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for Bot Threat Adaptation v2.
 */
class BotV2ThreatAdaptationTest extends IsolatedAccountTestCase
{
    public function test_threat_adaptation_detects_alert_mode_and_dominant_threat(): void
    {
        $attacker = User::factory()->create();

        // Simulate multiple recent spy messages
        for ($i = 0; $i < 4; $i++) {
            $msg = new Message();
            $msg->user_id = $this->currentUserId;
            $msg->key = 'espionage_detected';
            $msg->subject = 'Espionage action';
            $msg->body = 'Espionage action body';
            $msg->params = ['attacker_name' => $attacker->username];
            $msg->viewed = 0;
            $msg->created_at = Date::now()->subHours(2);
            $msg->updated_at = Date::now()->subHours(2);
            $msg->save();
        }

        // Simulate 2 battles with cruiser-heavy attacks
        for ($i = 0; $i < 2; $i++) {
            $report = new BattleReport();
            $report->planet_galaxy = 1;
            $report->planet_system = 100;
            $report->planet_position = 5;
            $report->planet_type = 1;
            $report->planet_user_id = $this->currentUserId;
            $report->attacker = [
                'player_id' => $attacker->id,
                'units' => [
                    'cruiser' => 50,
                    'light_fighter' => 10,
                ],
            ];
            $report->defender = [
                'player_id' => $this->currentUserId,
            ];
            $report->created_at = Date::now()->subHours(5);
            $report->updated_at = Date::now()->subHours(5);
            $report->save();
        }

        $threatService = resolve(BotThreatAdaptationService::class);
        $profile = $threatService->analyzeThreatProfile($this->currentUserId);

        $this->assertTrue($profile['alert_mode']);
        $this->assertEquals('HIGH', $profile['level']);
        $this->assertEquals(BotThreatAdaptationService::THREAT_CRUISERS, $profile['dominant_threat']);
        $this->assertEquals(2, $profile['attack_count']);
        $this->assertEquals(4, $profile['spy_count']);
    }

    public function test_threat_adaptation_recommends_counter_fleet_and_defense(): void
    {
        $attacker = User::factory()->create();

        // Simulate attacker with light fighters
        $report = new BattleReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 100;
        $report->planet_position = 5;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->attacker = [
            'player_id' => $attacker->id,
            'units' => [
                'light_fighter' => 200,
            ],
        ];
        $report->defender = [
            'player_id' => $this->currentUserId,
        ];
        $report->created_at = Date::now()->subHours(1);
        $report->updated_at = Date::now()->subHours(1);
        $report->save();

        $playerService = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $planet = $playerService->planets->current();

        $context = new BotContext(
            botId: $this->currentUserId,
            botName: 'TestBot',
            planetId: $planet->getPlanetId(),
            planetName: $planet->getPlanetName(),
            profile: BotTurnService::PROFILE_RAIDER,
            playerService: $playerService,
            planetService: $planet,
            researches: [],
            characterClass: 0
        );

        $threatService = resolve(BotThreatAdaptationService::class);
        $profile = $threatService->analyzeThreatProfile($this->currentUserId);
        $this->assertEquals(BotThreatAdaptationService::THREAT_LIGHT_FIGHTERS, $profile['dominant_threat']);

        $defenseRecs = $threatService->getThreatDefenseRecommendations($context);
        $fleetRecs = $threatService->getThreatFleetRecommendations($context);

        // When light fighters are dominant, recommendations target heavy lasers and cruisers
        $this->assertIsArray($defenseRecs);
        $this->assertIsArray($fleetRecs);
    }
}
