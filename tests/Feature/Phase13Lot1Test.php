<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Enums\CharacterClass;
use OGame\Factories\GameMessageFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Alliance;
use OGame\Models\BuddyRequest;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\IgnoredPlayer;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\SettingsService;
use OGame\Services\WreckFieldService;
use Tests\IsolatedAccountTestCase;

/**
 * Regression tests for Phase 13 Lot 1 (UI .ipiMenuHead fix & high-impact TODO cleanup).
 */
class Phase13Lot1Test extends IsolatedAccountTestCase
{
    public function testOverviewRendersIpiMenuTitleAndResolvedRouteLinks(): void
    {
        $response = $this->get('/overview');

        $response->assertStatus(200);
        $response->assertSeeHtml('class="ipiMenuTitle"');
        $response->assertSeeHtml(route('shop.index'));
        $response->assertSeeHtml(route('payment.overlay'));
        $response->assertDontSeeHtml('#TODO_shop');
        $response->assertDontSeeHtml('#TODO_premium');
        $response->assertDontSeeHtml('#TODO_page=payment');
    }

    public function testGalaxyActivityRespectsShowActivityMinutesOption(): void
    {
        $planetModel = $this->planetService->getPlanet();
        $planetModel->time_last_update = (int) Date::now()->subMinutes(30)->timestamp;
        $planetModel->save();

        $coords = $this->planetService->getPlanetCoordinates();

        $user = User::findOrFail($this->currentUserId);
        $user->options = ['show_activity_minutes' => true];
        $user->save();

        $this->get('/');

        $enabledResponse = $this->post('/ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);

        $enabledResponse->assertOk();
        $enabledResponse->assertJsonPath(
            'system.galaxyContent.' . ($coords->position - 1) . '.planets.0.activity.showMinutes',
            true
        );

        $user->options = ['show_activity_minutes' => false];
        $user->save();

        $disabledResponse = $this->post('/ajax/galaxy', [
            '_token' => csrf_token(),
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
        ]);

        $disabledResponse->assertOk();
        $disabledResponse->assertJsonPath(
            'system.galaxyContent.' . ($coords->position - 1) . '.planets.0.activity.showMinutes',
            false
        );
    }

    public function testMissileFlightTimeUsesWarFleetSpeedSetting(): void
    {
        $settingsService = resolve(SettingsService::class);
        $originalWarSpeed = $settingsService->fleetSpeedWar();

        try {
            $settingsService->set('fleet_speed_war', 5);

            $this->playerSetResearchLevel('impulse_drive', 5);
            $this->planetAddUnit('interplanetary_missile', 5);

            $foreignUser = User::factory()->create();
            $targetPlanet = $this->createPlanetAtSafeCoordinate($foreignUser->id, 13, 15, 2);
            $targetCoords = $targetPlanet->getPlanetCoordinates();
            $originCoords = $this->planetService->getPlanetCoordinates();

            $distance = abs($originCoords->system - $targetCoords->system);
            $expectedFlightTime = max(1, (int) ((30 + 60 * $distance) / 5));

            $overlayResponse = $this->get(route('galaxy.missile-attack.overlay', [
                'galaxy' => $targetCoords->galaxy,
                'system' => $targetCoords->system,
                'position' => $targetCoords->position,
                'type' => 1,
            ]));

            $overlayResponse->assertStatus(200);
            $overlayResponse->assertSeeHtml('data-duration="' . $expectedFlightTime . '"');

            $attackResponse = $this->post(route('galaxy.missile-attack'), [
                'galaxy' => $targetCoords->galaxy,
                'system' => $targetCoords->system,
                'position' => $targetCoords->position,
                'type' => 1,
                'missile_count' => 1,
                'target_priority' => 0,
            ]);

            $attackResponse->assertStatus(200);
            $attackResponse->assertJson(['success' => true]);

            $missionId = (int) $attackResponse->json('mission_id');
            $mission = FleetMission::findOrFail($missionId);
            $this->assertSame($expectedFlightTime, (int) ($mission->time_arrival - $mission->time_departure));
        } finally {
            $settingsService->set('fleet_speed_war', $originalWarSpeed);
        }
    }

    public function testEspionageReportDisplaysDynamicLootFleetDefenseValuesAndStatus(): void
    {
        $viewerUser = User::findOrFail($this->currentUserId);
        $viewerUser->character_class = CharacterClass::DISCOVERER->value;
        $viewerUser->save();
        resolve(PlayerServiceFactory::class)->make($this->currentUserId)->load($this->currentUserId);

        $foreignPlanet = $this->createForeignPlanet();
        $foreignCoords = $foreignPlanet->getPlanetCoordinates();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $this->assertNotNull($foreignPlayer);

        $foreignUser = $foreignPlayer->getUser();
        $foreignUser->time = (string) Date::now()->subDays(10)->timestamp;
        $foreignUser->save();

        $report = new EspionageReport();
        $report->planet_galaxy = $foreignCoords->galaxy;
        $report->planet_system = $foreignCoords->system;
        $report->planet_position = $foreignCoords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $foreignUser->id;
        $report->player_info = [
            'player_name' => $foreignUser->username,
            'player_id' => (string) $foreignUser->id,
        ];
        $report->ships = ['small_cargo' => 10];
        $report->defense = ['rocket_launcher' => 5];
        $report->resources = ['metal' => 100000, 'crystal' => 0, 'deuterium' => 0];
        $report->save();

        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'espionage_report';
        $message->params = [];
        $message->espionage_report_id = $report->id;
        $message->save();

        $gameMessage = GameMessageFactory::createGameMessage($message);
        $body = $gameMessage->getBody();
        $bodyFull = $gameMessage->getBodyFull();

        $this->assertStringContainsString('75%', $body);
        $this->assertStringContainsString('status_abbr_inactive', $body);
        $this->assertStringContainsString('40,000', $body);
        $this->assertStringContainsString('10,000', $body);
        $this->assertStringNotContainsString('693,000', $body);

        $expectedSpyCall = sprintf(
            'sendShipsWithPopup(6,%d,%d,%d,1,0)',
            $foreignCoords->galaxy,
            $foreignCoords->system,
            $foreignCoords->position
        );
        $this->assertStringContainsString($expectedSpyCall, $bodyFull);
        $this->assertStringContainsString('status_abbr_inactive', $bodyFull);

        // Null ships and defense sections should gracefully display '?'
        $unknownReport = new EspionageReport();
        $unknownReport->planet_galaxy = $foreignCoords->galaxy;
        $unknownReport->planet_system = $foreignCoords->system;
        $unknownReport->planet_position = $foreignCoords->position;
        $unknownReport->planet_type = 1;
        $unknownReport->planet_user_id = $foreignUser->id;
        $unknownReport->player_info = [
            'player_name' => $foreignUser->username,
            'player_id' => (string) $foreignUser->id,
        ];
        // Leave $unknownReport->ships and $unknownReport->defense unset (null)
        $unknownReport->resources = ['metal' => 1000, 'crystal' => 0, 'deuterium' => 0];
        $unknownReport->save();

        $unknownMessage = new Message();
        $unknownMessage->user_id = $this->currentUserId;
        $unknownMessage->key = 'espionage_report';
        $unknownMessage->params = [];
        $unknownMessage->espionage_report_id = $unknownReport->id;
        $unknownMessage->save();

        $unknownBody = GameMessageFactory::createGameMessage($unknownMessage)->getBody();
        $this->assertStringContainsString(': ?', $unknownBody);
    }

    public function testBuddyAndIgnoredListsRenderAllianceTags(): void
    {
        $alliance = Alliance::create([
            'alliance_tag' => 'P13',
            'alliance_name' => 'Phase 13 Alliance',
            'founder_user_id' => $this->currentUserId,
            'is_open' => true,
        ]);

        $buddyPlanet = $this->createForeignPlanet();
        $buddyPlayer = $buddyPlanet->getPlayer();
        $this->assertNotNull($buddyPlayer);
        $buddyUser = $buddyPlayer->getUser();
        $buddyUser->alliance_id = $alliance->id;
        $buddyUser->save();

        BuddyRequest::create([
            'sender_user_id' => $this->currentUserId,
            'receiver_user_id' => $buddyUser->id,
            'status' => BuddyRequest::STATUS_ACCEPTED,
            'viewed' => true,
        ]);

        $ignoredPlanet = $this->createForeignPlanet();
        $ignoredPlayer = $ignoredPlanet->getPlayer();
        $this->assertNotNull($ignoredPlayer);
        $ignoredUser = $ignoredPlayer->getUser();
        $ignoredUser->alliance_id = $alliance->id;
        $ignoredUser->save();

        IgnoredPlayer::create([
            'user_id' => $this->currentUserId,
            'ignored_user_id' => $ignoredUser->id,
        ]);

        $response = $this->get('/buddies');

        $response->assertStatus(200);
        $response->assertSeeHtml('[P13]');
        $response->assertSeeHtml(route('alliance.info', ['alliance_id' => $alliance->id]));
    }

    public function testTechtreeRapidfireLinksUseTechtreeAjaxRoute(): void
    {
        $response = $this->get(route('techtree.ajax', ['tab' => 2, 'object_id' => 204]));

        $response->assertStatus(200);
        $response->assertSeeHtml('/ajax/techtree?tab=2&amp;object_id=');
        $response->assertDontSeeHtml('#TODO_page=ajax');
    }

    public function testWreckFieldServicePopulatesUnitObject(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        $settingsService = resolve(SettingsService::class);
        $wreckFieldService = new WreckFieldService($player, $settingsService);
        $coords = $this->planetService->getPlanetCoordinates();

        $wreckFieldService->createWreckField($coords, [
            [
                'machine_name' => 'small_cargo',
                'quantity' => 12,
                'repair_progress' => 0,
            ],
        ], $this->currentUserId);

        $fields = $wreckFieldService->getAllWreckFieldsForCurrentPlanet($this->planetService);

        $this->assertNotEmpty($fields);
        $this->assertNotNull($fields[0]['ship_data'][0]['unit_object']);
        $this->assertSame('small_cargo', $fields[0]['ship_data'][0]['unit_object']->machine_name);
    }
}
