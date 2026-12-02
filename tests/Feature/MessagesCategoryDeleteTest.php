<?php

namespace Tests\Feature;

use OGame\Factories\GameMessageFactory;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\MessageService;
use Tests\AccountTestCase;

class MessagesCategoryDeleteTest extends AccountTestCase
{
    /**
     * Test bulk deleting messages by tab/subtab via MessageService and POST controller.
     */
    public function testDeleteMessagesByTabAndSubTab(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $messageService = resolve(MessageService::class, ['player' => $player]);
        $userId = $player->getId();

        // Create 3 espionage messages
        $espionageKeys = GameMessageFactory::GetGameMessageKeysByTab('fleets', 'espionage');
        $espKey = $espionageKeys[0];

        $combatKeys = GameMessageFactory::GetGameMessageKeysByTab('fleets', 'combat_reports');
        $combatKey = $combatKeys[0];

        // Seed messages for current user
        for ($i = 0; $i < 3; $i++) {
            $msg = new Message();
            $msg->user_id = $userId;
            $msg->key = $espKey;
            $msg->viewed = 0;
            $msg->save();
        }

        // Seed 2 combat report messages for current user
        for ($i = 0; $i < 2; $i++) {
            $msg = new Message();
            $msg->user_id = $userId;
            $msg->key = $combatKey;
            $msg->viewed = 0;
            $msg->save();
        }

        // Seed 1 espionage message for a different user
        $otherUser = User::factory()->create();
        $otherMsg = new Message();
        $otherMsg->user_id = $otherUser->id;
        $otherMsg->key = $espKey;
        $otherMsg->viewed = 0;
        $otherMsg->save();

        $this->assertEquals(3, Message::where('user_id', $userId)->where('key', $espKey)->count());
        $this->assertEquals(2, Message::where('user_id', $userId)->where('key', $combatKey)->count());

        // Test deleteMessagesByTabId for subtab 20 (espionage)
        $deleted = $messageService->deleteMessagesByTabId(20);
        $this->assertEquals(3, $deleted);

        // Verify espionage messages for current user are gone
        $this->assertEquals(0, Message::where('user_id', $userId)->where('key', $espKey)->count());
        // Verify combat reports are untouched
        $this->assertEquals(2, Message::where('user_id', $userId)->where('key', $combatKey)->count());
        // Verify other user's message is untouched
        $this->assertEquals(1, Message::where('user_id', $otherUser->id)->where('key', $espKey)->count());

        // Cleanup other user test message
        Message::where('user_id', $otherUser->id)->delete();
        $otherUser->delete();
    }

    /**
     * Test POST /messages endpoint with action 103 and messageId -1 (bulk delete).
     */
    public function testPostBulkDeleteControllerEndpoint(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $userId = $player->getId();
        $combatKeys = GameMessageFactory::GetGameMessageKeysByTab('fleets', 'combat_reports');
        $combatKey = $combatKeys[0];

        // Seed combat reports
        for ($i = 0; $i < 4; $i++) {
            $msg = new Message();
            $msg->user_id = $userId;
            $msg->key = $combatKey;
            $msg->viewed = 0;
            $msg->save();
        }

        $this->assertEquals(4, Message::where('user_id', $userId)->where('key', $combatKey)->count());

        // POST bulk delete for tabid 21 (combat reports)
        $response = $this->post('/messages', [
            'messageId' => -1,
            'tabid' => 21,
            'action' => 103,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'result' => true,
        ]);

        // Verify combat reports are deleted
        $this->assertEquals(0, Message::where('user_id', $userId)->where('key', $combatKey)->count());
    }

    /**
     * Test messages index page renders pre-rendered tab and subtab content for fast display.
     */
    public function testMessagesIndexPreRendersContent(): void
    {
        $response = $this->get('/messages');
        $response->assertStatus(200);

        // Verify outer tab container ui-id-2 is populated with tab content
        $response->assertSee('fleetsTab');
        // Verify subtab container ui-id-14 is pre-rendered with the subtab content
        $response->assertSee('fleetsgenericpage');
        // Verify trash delete action is present
        $response->assertSee('js_actionKillAll');
    }

    /**
     * Test localized subtab titles and delete-all action across all message categories.
     */
    public function testLocalizedSubtabNamesAndDefaultCategoryTrashBoxes(): void
    {
        app()->setLocale('fr');

        $fleetsResponse = $this->get('/ajax/messages?tab=fleets');
        $fleetsResponse->assertStatus(200);
        $fleetsResponse->assertSeeHtml('data-subtabname="' . __('t_ingame.messages.subtab_combat') . '"');
        $fleetsResponse->assertSeeHtml('data-subtabname="' . __('t_ingame.messages.subtab_trash') . '"');

        $commResponse = $this->get('/ajax/messages?tab=communication');
        $commResponse->assertStatus(200);
        $commResponse->assertSeeHtml('data-subtabname="' . __('t_ingame.messages.subtab_messages') . '"');
        $commResponse->assertSeeHtml('data-subtabname="' . __('t_ingame.messages.subtab_information') . '"');
        $commResponse->assertSeeHtml('data-subtabname="' . __('t_ingame.messages.subtab_trash') . '"');

        $expectedDefaultTabs = [
            'economy' => 3,
            'system' => 4,
            'universe' => 5,
            'favorites' => 6,
        ];

        foreach ($expectedDefaultTabs as $tab => $expectedTabId) {
            $tabResponse = $this->get('/ajax/messages?tab=' . $tab);
            $tabResponse->assertStatus(200);
            $tabResponse->assertSeeHtml('default_trash_box');
            $tabResponse->assertSeeHtml('js_actionKillAll" data-tabid="' . $expectedTabId . '"');
        }
    }

    /**
     * Test bulk deleting messages works for default categories (economy, system, universe) and communication information.
     */
    public function testBulkDeleteDefaultAndCommunicationTabs(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $userId = $player->getId();

        $tabsToVerify = [
            3 => GameMessageFactory::GetGameMessageKeysByTab('economy')[0] ?? null,
            4 => GameMessageFactory::GetGameMessageKeysByTab('system')[0] ?? null,
            5 => GameMessageFactory::GetGameMessageKeysByTab('universe')[0] ?? null,
            14 => GameMessageFactory::GetGameMessageKeysByTab('communication', 'information')[0] ?? null,
        ];

        foreach ($tabsToVerify as $tabId => $messageKey) {
            if ($messageKey === null) {
                continue;
            }

            $msg = new Message();
            $msg->user_id = $userId;
            $msg->key = $messageKey;
            $msg->viewed = 0;
            $msg->save();

            $this->assertGreaterThanOrEqual(
                1,
                Message::where('user_id', $userId)->where('key', $messageKey)->count()
            );

            $response = $this->post('/messages', [
                'messageId' => -1,
                'tabid' => $tabId,
                'action' => 103,
            ]);

            $response->assertStatus(200);
            $response->assertJson(['result' => true]);
            $this->assertSame(0, Message::where('user_id', $userId)->where('key', $messageKey)->count());
        }
    }
}
