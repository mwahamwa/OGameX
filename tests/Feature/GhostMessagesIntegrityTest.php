<?php

namespace Tests\Feature;

use OGame\Factories\GameMessageFactory;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\Models\Message;
use OGame\Services\MessageService;
use Tests\AccountTestCase;

class GhostMessagesIntegrityTest extends AccountTestCase
{
    /**
     * Test that all message classes in app/GameMessages are registered in GameMessageFactory.
     */
    public function testAllGameMessageClassesAreRegistered(): void
    {
        $files = glob(app_path('GameMessages/*.php')) ?: [];
        $registeredClasses = array_values(GameMessageFactory::getAllGameMessages());
        $registeredClassNames = array_map(fn ($msg) => get_class($msg), $registeredClasses);

        foreach ($files as $file) {
            $className = 'OGame\\GameMessages\\' . basename($file, '.php');
            if (is_subclass_of($className, GameMessage::class)) {
                $this->assertContains(
                    $className,
                    $registeredClassNames,
                    "GameMessage class {$className} must be registered in GameMessageFactory::\$gameMessageClasses."
                );
            }
        }
    }

    /**
     * Test that all registered message classes belong to valid tabs and subtabs in MessageService.
     */
    public function testAllGameMessagesHaveValidTabsAndSubTabs(): void
    {
        $validTabs = [
            'fleets' => ['espionage', 'combat_reports', 'expeditions', 'transport', 'other'],
            'communication' => ['messages', 'information'],
            'economy' => ['economy'],
            'universe' => ['universe'],
            'system' => ['system'],
            'favorites' => ['favorites'],
        ];

        $gameMessages = GameMessageFactory::getAllGameMessages();

        foreach ($gameMessages as $key => $gameMessage) {
            $tab = $gameMessage->getTab();
            $subtab = $gameMessage->getSubtab();

            $this->assertArrayHasKey(
                $tab,
                $validTabs,
                "Message '{$key}' has invalid tab '{$tab}'."
            );

            $this->assertContains(
                $subtab,
                $validTabs[$tab],
                "Message '{$key}' with tab '{$tab}' has invalid subtab '{$subtab}'."
            );
        }
    }

    /**
     * Test that an alliance notification message correctly appears in communication tab,
     * updates the unread badge, and disappears when marked as viewed (no ghost messages).
     */
    public function testAllianceMessageIntegrityAndNoGhostMessages(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $messageService = resolve(MessageService::class, ['player' => $player]);

        $initialUnread = $messageService->getUnreadMessagesCount();

        // Create an alliance application accepted message
        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = 'alliance_application_accepted';
        $message->params = ['alliance_name' => 'Solar Empire', 'alliance_tag' => 'SE'];
        $message->save();

        // Unread count must increment
        $this->assertEquals($initialUnread + 1, $messageService->getUnreadMessagesCount());

        // Must be visible in communication -> information tab
        $tabResult = $messageService->getMessagesForTab('communication', 'information', 1);
        $this->assertNotEmpty($tabResult['messages']);

        $found = false;
        foreach ($tabResult['messages'] as $msg) {
            if ($msg->getKey() === 'alliance_application_accepted') {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Alliance notification must be visible in communication/information tab.');

        // Message should now be automatically marked as viewed after being loaded
        $this->assertEquals($initialUnread, $messageService->getUnreadMessagesCount());
    }
}
