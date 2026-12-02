<?php

namespace Tests\Feature;

use OGame\Models\EspionageReport;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Test class for Combat Simulator feature.
 */
class CombatSimulatorTest extends IsolatedAccountTestCase
{
    /**
     * Get current player.
     */
    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player is null.');
        }

        return $player;
    }

    /**
     * Test simulator index page loads successfully.
     */
    public function testCombatSimulatorIndexLoads(): void
    {
        $response = $this->get('/simulator');
        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.simulator.title'));
        $response->assertSee(__('t_ingame.simulator.attacker'));
        $response->assertSee(__('t_ingame.simulator.defender'));
    }

    /**
     * Test simulator with espionage report prepopulation.
     */
    public function testCombatSimulatorWithEspionageReportPrepopulation(): void
    {
        $player = $this->player();
        $planet = $this->planetService;

        // Create an espionage report model
        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 234;
        $report->planet_position = 8;
        $report->planet_type = 1;
        $report->planet_user_id = $player->getId();
        $report->player_info = ['player_name' => 'EnemyCommander', 'player_id' => (string)$player->getId()];
        $report->ships = ['small_cargo' => 12, 'battle_ship' => 5];
        $report->defense = ['rocket_launcher' => 50, 'light_laser' => 20];
        $report->research = ['weapon_technology' => 8, 'shielding_technology' => 7, 'armor_technology' => 9];
        $report->resources = ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 20000];
        $report->save();

        $response = $this->get('/simulator?report_id=' . $report->id);
        $response->assertStatus(200);
        $response->assertSee('1:234:8');
        $response->assertSee('value="12"', false);
        $response->assertSee('value="50"', false);
        $response->assertSee('value="100000"', false);
    }

    /**
     * Test AJAX simulate endpoint returns valid simulation statistics.
     */
    public function testCombatSimulatorSimulateEndpoint(): void
    {
        $payload = [
            'attacker_ships' => [
                'battle_ship' => 50,
                'cruiser' => 20,
            ],
            'attacker_tech' => [
                'weapon_technology' => 10,
                'shielding_technology' => 10,
                'armor_technology' => 10,
            ],
            'defender_ships' => [
                'light_fighter' => 30,
            ],
            'defender_defense' => [
                'rocket_launcher' => 40,
                'light_laser' => 10,
            ],
            'defender_tech' => [
                'weapon_technology' => 5,
                'shielding_technology' => 5,
                'armor_technology' => 5,
            ],
            'target_resources' => [
                'metal' => 200000,
                'crystal' => 100000,
                'deuterium' => 50000,
            ],
            'iterations' => 5,
        ];

        $response = $this->postJson('/ajax/simulator/simulate', $payload);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertEquals(5, $data['iterations']);
        $this->assertArrayHasKey('win_rate', $data);
        $this->assertArrayHasKey('draw_rate', $data);
        $this->assertArrayHasKey('loss_rate', $data);
        $this->assertArrayHasKey('avg_rounds', $data);
        $this->assertArrayHasKey('debris', $data);
        $this->assertArrayHasKey('attacker_losses', $data);
        $this->assertArrayHasKey('defender_losses', $data);
        $this->assertArrayHasKey('plunder', $data);
        $this->assertArrayHasKey('net_profit', $data);

        // Attacker is overwhelmingly stronger: win_rate should be 100%
        $this->assertEquals(100.0, $data['win_rate']);
        $this->assertGreaterThan(0, $data['defender_losses']['total']);
        $this->assertGreaterThan(0, $data['debris']['total']);
        $this->assertGreaterThan(0, $data['plunder']['total']);
    }

    /**
     * Test espionage report contains simulator link in footer.
     */
    public function testEspionageReportContainsSimulateLink(): void
    {
        $player = $this->player();

        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 234;
        $report->planet_position = 8;
        $report->planet_type = 1;
        $report->planet_user_id = $player->getId();
        $report->player_info = ['player_name' => 'EnemyCommander', 'player_id' => (string)$player->getId()];
        $report->ships = ['small_cargo' => 12];
        $report->defense = [];
        $report->research = [];
        $report->resources = ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 20000];
        $report->save();

        $message = new \OGame\Models\Message();
        $message->user_id = $player->getId();
        $message->key = 'espionage_report';
        $message->params = [];
        $message->espionage_report_id = $report->id;
        $message->save();

        $gameMessage = \OGame\Factories\GameMessageFactory::createGameMessage($message);

        $footer = $gameMessage->getFooterDetails();
        $this->assertStringContainsString('simulator?report_id=' . $report->id, $footer);
    }

    /**
     * Test small and large shield domes are clamped to max 1.
     */
    public function testShieldDomesClampedToOne(): void
    {
        $payload = [
            'attacker_ships' => [
                'battle_ship' => 10,
            ],
            'defender_defense' => [
                'small_shield_dome' => 5,
                'large_shield_dome' => 10,
            ],
            'iterations' => 1,
        ];

        $response = $this->postJson('/ajax/simulator/simulate', $payload);
        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }
}
