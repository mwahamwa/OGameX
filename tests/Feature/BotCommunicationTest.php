<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Str;
use Modules\Bots\Services\BotCommunicationService;
use Modules\Bots\Services\BotTurnService;
use OGame\Models\Alliance;
use OGame\Models\BuddyRequest;
use OGame\Models\ChatMessage;
use OGame\Models\User;
use OGame\Services\BuddyService;
use OGame\Services\ChatService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for bot communication and social interactions.
 */
class BotCommunicationTest extends IsolatedAccountTestCase
{
    /**
     * Tests that a bot replies appropriately to greeting messages.
     *
     * @throws BindingResolutionException
     */
    public function testBotRepliesToGreetingDirectMessage(): void
    {
        $botCommunicationService = app(BotCommunicationService::class);
        $chatService = app(ChatService::class);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Create external player user
        $humanUser = User::factory()->create([
            'username' => 'HumanCommander_' . uniqid(),
            'is_bot' => false,
        ]);

        // Player sends a direct message to the bot
        $incomingMsg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Salut commandant ! Comment ça va ?');

        // Bot processes incoming message
        $botCommunicationService->processIncomingDirectMessages($player, 'MINEUR');

        // Verify bot reply
        $reply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('recipient_id', $humanUser->id)
            ->where('reply_to_id', $incomingMsg->id)
            ->first();

        $this->assertNotNull($reply, 'Le bot doit envoyer une réponse directe.');
        $this->assertStringContainsString('mines', $reply->message);
        $this->assertStringContainsString($humanUser->username, $reply->message);
    }

    /**
     * Tests profile-tailored replies (trade, threat, diplomacy).
     *
     * @throws BindingResolutionException
     */
    public function testBotRepliesToTradeAndThreatMessages(): void
    {
        $botCommunicationService = app(BotCommunicationService::class);
        $chatService = app(ChatService::class);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $humanUser = User::factory()->create([
            'username' => 'Trader_' . uniqid(),
            'is_bot' => false,
        ]);

        // Trade message received by a RAIDER bot
        $tradeMsg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Tu veux échanger du métal contre mon deutérium ?');
        $botCommunicationService->processIncomingDirectMessages($player, 'RAIDEUR');

        $tradeReply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('reply_to_id', $tradeMsg->id)
            ->first();

        $this->assertNotNull($tradeReply);
        $this->assertStringContainsString('troc', $tradeReply->message);

        // Threat message received by a SCIENTIST bot
        $threatMsg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Je vais détruire ta planète sale bot !');
        $botCommunicationService->processIncomingDirectMessages($player, 'SCIENTIFIQUE');

        $threatReply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('reply_to_id', $threatMsg->id)
            ->first();

        $this->assertNotNull($threatReply);
        $this->assertStringContainsString('simulations', $threatReply->message);
    }

    /**
     * Tests that bots automatically accept incoming buddy requests.
     *
     * @throws BindingResolutionException
     */
    public function testBotAcceptsIncomingBuddyRequest(): void
    {
        $botCommunicationService = app(BotCommunicationService::class);
        $buddyService = app(BuddyService::class);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        $humanUser = User::factory()->create([
            'username' => 'FriendRequester_' . uniqid(),
            'is_bot' => false,
        ]);

        // Player sends a buddy request to the bot
        $buddyRequest = $buddyService->sendRequest($humanUser->id, $this->currentUserId, 'Deviens mon allié !');

        $this->assertSame(BuddyRequest::STATUS_PENDING, $buddyRequest->status);

        // Bot processes buddy requests
        $botCommunicationService->processBuddyRequests($player);

        // Verify acceptance
        $updatedRequest = BuddyRequest::find($buddyRequest->id);
        $this->assertNotNull($updatedRequest);
        $this->assertSame(BuddyRequest::STATUS_ACCEPTED, $updatedRequest->status);
    }

    /**
     * Tests posting ambient messages in alliance chat.
     *
     * @throws BindingResolutionException
     */
    public function testBotPostsAmbianceInAllianceChat(): void
    {
        $botCommunicationService = app(BotCommunicationService::class);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Create an alliance
        $alliance = Alliance::create([
            'alliance_name' => 'Amb ' . Str::random(8),
            'alliance_tag' => strtoupper(Str::random(6)),
            'founder_user_id' => $this->currentUserId,
            'is_open' => true,
        ]);

        $botUser = $player->getUser();
        $allianceId = $alliance->id;
        $this->assertGreaterThan(0, $allianceId);
        /** @var int<0, max> $allianceId */
        $botUser->alliance_id = $allianceId;
        $botUser->save();

        // Force ambient message dispatch
        $botCommunicationService->processAllianceChatAmbiance($player, 'MINEUR', null, true);

        $allianceMessage = ChatMessage::where('alliance_id', $allianceId)
            ->where('sender_id', $this->currentUserId)
            ->first();

        $this->assertNotNull($allianceMessage, "Le message d'ambiance doit être publié dans l'alliance.");
        $this->assertStringContainsString("Rapport d'extraction", $allianceMessage->message);
    }

    /**
     * Tests full communication integration inside BotTurnService.
     *
     * @throws BindingResolutionException
     */
    public function testBotTurnExecutesCommunication(): void
    {
        $botTurnService = app(BotTurnService::class);
        $chatService = app(ChatService::class);
        $buddyService = app(BuddyService::class);

        // Mark test user as a bot
        $botUser = User::find($this->currentUserId);
        $this->assertNotNull($botUser);
        $botUser->is_bot = true;
        $botUser->save();

        $humanUser = User::factory()->create([
            'username' => 'TurnUser_' . uniqid(),
            'is_bot' => false,
        ]);

        // Send direct message and buddy request
        $msg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Bonjour cher bot');
        $req = $buddyService->sendRequest($humanUser->id, $this->currentUserId, 'Amis ?');

        // Execute full bot turn
        $botTurnService->processBotTurn($this->currentUserId, null, true);

        // Verify both actions
        $reply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('reply_to_id', $msg->id)
            ->first();
        $this->assertNotNull($reply, 'Le tour de bot doit répondre aux messages privés.');

        $updatedReq = BuddyRequest::find($req->id);
        $this->assertNotNull($updatedReq);
        $this->assertSame(BuddyRequest::STATUS_ACCEPTED, $updatedReq->status, "Le tour de bot doit accepter les demandes d'ami.");
    }
}
