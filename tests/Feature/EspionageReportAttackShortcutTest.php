<?php

namespace Tests\Feature;

use OGame\Factories\GameMessageFactory;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use Tests\IsolatedAccountTestCase;

/**
 * Test direct attack shortcuts from espionage reports and fleet pre-population.
 */
class EspionageReportAttackShortcutTest extends IsolatedAccountTestCase
{
    /**
     * Test espionage report contains both attack and simulate links in footer details.
     */
    public function testEspionageReportContainsAttackAndSimulateLinksInFooter(): void
    {
        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 234;
        $report->planet_position = 8;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->player_info = ['player_name' => 'EnemyCommander', 'player_id' => (string)$this->currentUserId];
        $report->ships = ['small_cargo' => 10];
        $report->defense = [];
        $report->research = [];
        $report->resources = ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 20000];
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->params = [];
        $message->espionage_report_id = $report->id;
        $message->save();

        $gameMessage = GameMessageFactory::createGameMessage($message);
        $footer = $gameMessage->getFooterDetails();

        // Check attack link with target coordinates and mission 1
        $this->assertStringContainsString('fleet?galaxy=1', $footer);
        $this->assertStringContainsString('system=234', $footer);
        $this->assertStringContainsString('position=8', $footer);
        $this->assertStringContainsString('type=1', $footer);
        $this->assertStringContainsString('mission=1', $footer);

        // Check simulate link
        $this->assertStringContainsString('simulator?report_id=' . $report->id, $footer);
    }

    /**
     * Test compact espionage report body contains calculated cargo attack links.
     */
    public function testEspionageReportCompactBodyContainsCargoAttackLinks(): void
    {
        $coords = $this->planetService->getPlanetCoordinates();

        $report = new EspionageReport();
        $report->planet_galaxy = $coords->galaxy;
        $report->planet_system = $coords->system;
        $report->planet_position = $coords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $this->currentUserId;
        $report->player_info = ['player_name' => 'TargetPlayer', 'player_id' => (string)$this->currentUserId];
        $report->ships = [];
        $report->defense = [];
        $report->research = [];
        // Total resources: 170,000 -> 50% plunder = 85,000
        // Small Cargo: ceil(85,000 / 5,000) = 17
        // Large Cargo: ceil(85,000 / 25,000) = 4
        $report->resources = ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 20000];
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->params = [];
        $message->espionage_report_id = $report->id;
        $message->save();

        $gameMessage = GameMessageFactory::createGameMessage($message);
        $body = $gameMessage->getBody();

        $this->assertStringContainsString('am202=17', $body);
        $this->assertStringContainsString('am203=4', $body);
        $this->assertStringContainsString('S.Cargo: 17', $body);
        $this->assertStringContainsString('L.Cargo: 4', $body);
        $this->assertStringContainsString('Loot: 85,000', $body);
    }

    /**
     * Test fleet dispatch page pre-populates target coordinates and mission.
     */
    public function testFleetDispatchPrepopulatesTargetCoordinatesAndMission(): void
    {
        $response = $this->get('/fleet?galaxy=2&system=150&position=6&type=1&mission=1');
        $response->assertStatus(200);

        // Check target coordinates in JS targetPlanet config
        $response->assertSee('"galaxy": 2', false);
        $response->assertSee('"system": 150', false);
        $response->assertSee('"position": 6', false);
        $response->assertSee('var mission = 1;', false);
    }

    /**
     * Test fleet dispatch page pre-populates shipsToSend from query parameters.
     */
    public function testFleetDispatchPrepopulatesShipsToSendFromQuery(): void
    {
        $this->planetAddUnit('small_cargo', 30);
        $this->planetAddUnit('large_cargo', 10);

        $response = $this->get('/fleet?galaxy=1&system=50&position=4&type=1&mission=1&am202=15&am203=5');
        $response->assertStatus(200);

        // Check shipsToSend JSON contains the pre-populated values
        $response->assertSee('{"id":202,"number":15}', false);
        $response->assertSee('{"id":203,"number":5}', false);
    }

    /**
     * Test fleet dispatch page caps shipsToSend to available amounts on planet.
     */
    public function testFleetDispatchCapsShipsToSendToAvailableAmount(): void
    {
        $this->planetAddUnit('small_cargo', 8);

        // Request 50 small cargos when only 8 are available
        $response = $this->get('/fleet?galaxy=1&system=50&position=4&type=1&mission=1&am202=50');
        $response->assertStatus(200);

        // Should be capped to 8
        $response->assertSee('{"id":202,"number":8}', false);
    }
}
