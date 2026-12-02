<?php

namespace Tests\Feature;

use Illuminate\Contracts\Container\BindingResolutionException;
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
 * Tests fonctionnels pour la communication et les interactions sociales des bots (Étape 4).
 */
class BotCommunicationTest extends IsolatedAccountTestCase
{
    /**
     * Teste que le bot répond intelligemment aux messages de salutation.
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

        // Créer un utilisateur joueur externe
        $humanUser = User::factory()->create([
            'username' => 'HumanCommander_' . uniqid(),
            'is_bot' => false,
        ]);

        // Le joueur envoie un MP au bot
        $incomingMsg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Salut commandant ! Comment ça va ?');

        // Traitement par le bot
        $botCommunicationService->processIncomingDirectMessages($player, 'MINEUR');

        // Vérifier la réponse du bot
        $reply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('recipient_id', $humanUser->id)
            ->where('reply_to_id', $incomingMsg->id)
            ->first();

        $this->assertNotNull($reply, 'Le bot doit envoyer une réponse directe.');
        $this->assertStringContainsString('mines', $reply->message);
        $this->assertStringContainsString($humanUser->username, $reply->message);
    }

    /**
     * Teste les réponses adaptées selon les profils (commerce, menace, diplomatie).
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

        // Message de commerce reçu par un bot RAIDEUR
        $tradeMsg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Tu veux échanger du métal contre mon deutérium ?');
        $botCommunicationService->processIncomingDirectMessages($player, 'RAIDEUR');

        $tradeReply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('reply_to_id', $tradeMsg->id)
            ->first();

        $this->assertNotNull($tradeReply);
        $this->assertStringContainsString('troc', $tradeReply->message);

        // Message de menace reçu par un bot SCIENTIFIQUE
        $threatMsg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Je vais détruire ta planète sale bot !');
        $botCommunicationService->processIncomingDirectMessages($player, 'SCIENTIFIQUE');

        $threatReply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('reply_to_id', $threatMsg->id)
            ->first();

        $this->assertNotNull($threatReply);
        $this->assertStringContainsString('simulations', $threatReply->message);
    }

    /**
     * Teste que le bot accepte automatiquement les demandes d'amitié reçues.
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

        // Le joueur envoie une demande d'ami au bot
        $buddyRequest = $buddyService->sendRequest($humanUser->id, $this->currentUserId, 'Deviens mon allié !');

        $this->assertSame(BuddyRequest::STATUS_PENDING, $buddyRequest->status);

        // Traitement par le bot
        $botCommunicationService->processBuddyRequests($player);

        // Vérifier l'acceptation
        $updatedRequest = BuddyRequest::find($buddyRequest->id);
        $this->assertNotNull($updatedRequest);
        $this->assertSame(BuddyRequest::STATUS_ACCEPTED, $updatedRequest->status);
    }

    /**
     * Teste la publication de messages d'ambiance dans le chat d'alliance.
     *
     * @throws BindingResolutionException
     */
    public function testBotPostsAmbianceInAllianceChat(): void
    {
        $botCommunicationService = app(BotCommunicationService::class);

        /** @var PlayerService $player */
        $player = app(PlayerService::class);
        $player->load($this->currentUserId);

        // Créer une alliance
        $alliance = Alliance::create([
            'alliance_name' => 'Amb ' . \Illuminate\Support\Str::random(8),
            'alliance_tag' => strtoupper(\Illuminate\Support\Str::random(6)),
            'founder_user_id' => $this->currentUserId,
            'is_open' => true,
        ]);

        $botUser = $player->getUser();
        $allianceId = $alliance->id;
        $this->assertGreaterThan(0, $allianceId);
        /** @var int<0, max> $allianceId */
        $botUser->alliance_id = $allianceId;
        $botUser->save();

        // Forcer l'envoi d'ambiance
        $botCommunicationService->processAllianceChatAmbiance($player, 'MINEUR', null, true);

        $allianceMessage = ChatMessage::where('alliance_id', $allianceId)
            ->where('sender_id', $this->currentUserId)
            ->first();

        $this->assertNotNull($allianceMessage, "Le message d'ambiance doit être publié dans l'alliance.");
        $this->assertStringContainsString("Rapport d'extraction", $allianceMessage->message);
    }

    /**
     * Teste l'intégration complète de la communication dans BotTurnService.
     *
     * @throws BindingResolutionException
     */
    public function testBotTurnExecutesCommunication(): void
    {
        $botTurnService = app(BotTurnService::class);
        $chatService = app(ChatService::class);
        $buddyService = app(BuddyService::class);

        // Marquer l'utilisateur de test comme bot
        $botUser = User::find($this->currentUserId);
        $this->assertNotNull($botUser);
        $botUser->is_bot = true;
        $botUser->save();

        $humanUser = User::factory()->create([
            'username' => 'TurnUser_' . uniqid(),
            'is_bot' => false,
        ]);

        // Envoyer MP et Buddy Request
        $msg = $chatService->sendDirectMessage($humanUser->id, $this->currentUserId, 'Bonjour cher bot');
        $req = $buddyService->sendRequest($humanUser->id, $this->currentUserId, 'Amis ?');

        // Exécuter le tour complet
        $botTurnService->processBotTurn($this->currentUserId, null, true);

        // Vérifier les deux actions
        $reply = ChatMessage::where('sender_id', $this->currentUserId)
            ->where('reply_to_id', $msg->id)
            ->first();
        $this->assertNotNull($reply, 'Le tour de bot doit répondre aux messages privés.');

        $updatedReq = BuddyRequest::find($req->id);
        $this->assertNotNull($updatedReq);
        $this->assertSame(BuddyRequest::STATUS_ACCEPTED, $updatedReq->status, "Le tour de bot doit accepter les demandes d'ami.");
    }
}
