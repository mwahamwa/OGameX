<?php

namespace Tests\Feature;

use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\MessageService;
use Tests\AccountTestCase;
use Tests\Traits\CreatesForeignFixtures;

class MessageCommentsTest extends AccountTestCase
{
    use CreatesForeignFixtures;

    public function testUserCanCommentOnEspionageReport(): void
    {
        $messageService = resolve(MessageService::class);
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }

        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        if ($foreignPlayer === null) {
            $this->fail('Foreign player not found.');
        }

        $espionageReport = new EspionageReport();
        $espionageReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $espionageReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $espionageReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $espionageReport->planet_user_id = $foreignPlayer->getId();
        $espionageReport->resources = ['metal' => 1000, 'crystal' => 500, 'deuterium' => 100, 'energy' => 1000];
        $espionageReport->debris = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $espionageReport->buildings = ['metal_mine' => 5];
        $espionageReport->research = ['energy_technology' => 3];
        $espionageReport->ships = ['small_cargo' => 2];
        $espionageReport->defense = [];
        $espionageReport->player_info = ['player_name' => $foreignPlayer->getUsername(false), 'player_status' => 'active'];
        $espionageReport->save();

        $message = $messageService->sendEspionageReportMessageToPlayer($player, $espionageReport->id);

        $this->get('/');

        $response = $this->post('/messages', [
            '_token' => csrf_token(),
            'messageId' => $message->id,
            'action' => 108,
            'text' => "Spy target note\n<script>alert(1)</script>",
        ]);

        $response->assertOk();
        $response->assertJsonPath('error', false);
        $response->assertJsonPath('commentcount', 1);
        $this->assertNotEmpty($response->json('newAjaxToken'));
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', (string) $response->json('commentcontent'));
        $this->assertStringNotContainsString('<script>alert(1)</script>', (string) $response->json('commentcontent'));

        $message->refresh();
        $this->assertCount(1, $message->params['comments'] ?? []);

        $espionageReport->refresh();
        $this->assertCount(1, $espionageReport->player_info['comments'] ?? []);

        $detailResponse = $this->get('/ajax/messages/' . $message->id);
        $detailResponse->assertOk();
        $detailResponse->assertSeeHtml('id="newCommentForm"');
        $detailResponse->assertSeeHtml('Spy target note');
        $detailResponse->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;');
        $detailResponse->assertDontSeeHtml('<script>alert(1)</script>');
    }

    public function testUserCanCommentOnBattleReport(): void
    {
        $messageService = resolve(MessageService::class);
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }

        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        if ($foreignPlayer === null) {
            $this->fail('Foreign player not found.');
        }

        $battleReport = new BattleReport();
        $battleReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $battleReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $battleReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $battleReport->planet_user_id = $foreignPlayer->getId();
        $battleReport->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 1000,
            'units' => [],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];
        $battleReport->defender = [
            'player_id' => $foreignPlayer->getId(),
            'resource_loss' => 2000,
            'units' => [],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];
        $battleReport->rounds = [];
        $battleReport->loot = ['percentage' => 50, 'metal' => 500, 'crystal' => 250, 'deuterium' => 50];
        $battleReport->debris = ['metal' => 0, 'crystal' => 0];
        $battleReport->repaired_defenses = [];
        $battleReport->save();

        $message = $messageService->sendBattleReportMessageToPlayer($player, $battleReport->id);

        $this->get('/');

        $response = $this->post('/messages', [
            '_token' => csrf_token(),
            'messageId' => $message->id,
            'action' => 108,
            'text' => 'Good combat profit!',
        ]);

        $response->assertOk();
        $response->assertJsonPath('error', false);
        $response->assertJsonPath('commentcount', 1);

        $detailResponse = $this->get('/ajax/messages/' . $message->id);
        $detailResponse->assertOk();
        $detailResponse->assertSeeHtml('id="newCommentForm"');
        $detailResponse->assertSee('Good combat profit!');
    }

    public function testCommentTooShortAndUnauthorizedMessageAreRejected(): void
    {
        $this->get('/');

        $shortResponse = $this->post('/messages', [
            '_token' => csrf_token(),
            'messageId' => 1,
            'action' => 108,
            'text' => 'a',
        ]);

        $shortResponse->assertOk();
        $shortResponse->assertJsonPath('error', true);
        $shortResponse->assertJsonPath('message', __('t_ingame.messages.too_few_chars'));
        $this->assertNotEmpty($shortResponse->json('newAjaxToken'));

        $otherUser = User::factory()->create();
        $foreignMessage = new Message();
        $foreignMessage->user_id = $otherUser->id;
        $foreignMessage->key = 'welcome_message';
        $foreignMessage->params = ['player' => 'Someone'];
        $foreignMessage->save();

        $unauthorizedResponse = $this->post('/messages', [
            '_token' => csrf_token(),
            'messageId' => $foreignMessage->id,
            'action' => 108,
            'text' => 'Unauthorized comment attempt',
        ]);

        $unauthorizedResponse->assertStatus(404);
        $unauthorizedResponse->assertJsonPath('error', true);
        $foreignMessage->refresh();
        $this->assertArrayNotHasKey('comments', $foreignMessage->params ?? []);
    }
}
