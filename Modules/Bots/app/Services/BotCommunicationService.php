<?php

namespace Modules\Bots\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use OGame\Models\BuddyRequest;
use OGame\Models\ChatMessage;
use OGame\Models\User;
use OGame\Services\BuddyService;
use OGame\Services\ChatService;
use OGame\Services\PlayerService;
use Throwable;

/**
 * Service gérant la communication, les réponses aux messages privés,
 * les demandes d'amis et l'animation du chat d'alliance pour les bots.
 */
class BotCommunicationService
{
    public function __construct(
        private ChatService $chatService,
        private BuddyService $buddyService
    ) {
    }

    /**
     * Traite l'ensemble du cycle de communication d'un bot.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processBotCommunication(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        $this->processIncomingDirectMessages($player, $profile, $logger);
        $this->processBuddyRequests($player, $logger);
        $this->processAllianceChatAmbiance($player, $profile, $logger);
    }

    /**
     * Analyse et répond aux messages directs reçus par le bot.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processIncomingDirectMessages(PlayerService $player, string $profile, callable|null $logger = null): void
    {
        $botId = $player->getId();

        $incomingMessages = ChatMessage::where('recipient_id', $botId)
            ->whereNull('alliance_id')
            ->where('created_at', '>=', Date::now()->subDays(2))
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($incomingMessages as $message) {
            if ($message->sender_id === $botId) {
                continue;
            }

            // Vérifier si le bot a déjà répondu à ce message spécifique
            $alreadyReplied = ChatMessage::where('sender_id', $botId)
                ->where('reply_to_id', $message->id)
                ->exists();

            if ($alreadyReplied) {
                continue;
            }

            $sender = User::find($message->sender_id);
            $senderName = $sender !== null ? $sender->username : 'Commandant';

            $replyText = $this->generateReplyContent($message->message, $profile, $senderName);

            try {
                $this->chatService->sendDirectMessage($botId, $message->sender_id, $replyText, $message->id);

                if ($logger) {
                    $logger("   💬 Réponse MP envoyée à {$senderName} [{$profile}] : \"{$replyText}\"");
                }
            } catch (Throwable $e) {
                $this->logJson('BOT_CHAT_REPLY_ERROR', [
                    'bot_id' => $botId,
                    'sender_id' => $message->sender_id,
                ], $e);
            }
        }
    }

    /**
     * Traite et valide les demandes d'amitié reçues.
     *
     * @param PlayerService $player
     * @param (callable(string): void)|null $logger
     * @return void
     */
    public function processBuddyRequests(PlayerService $player, callable|null $logger = null): void
    {
        $botId = $player->getId();

        $pendingRequests = BuddyRequest::where('receiver_user_id', $botId)
            ->where('status', BuddyRequest::STATUS_PENDING)
            ->get();

        foreach ($pendingRequests as $request) {
            try {
                $this->buddyService->acceptRequest($request->id, $botId);

                $sender = User::find($request->sender_user_id);
                $senderName = $sender !== null ? $sender->username : "Joueur #{$request->sender_user_id}";

                if ($logger) {
                    $logger("   🤝 Demande d'ami acceptée de la part de {$senderName}");
                }
            } catch (Throwable $e) {
                $this->logJson('BOT_BUDDY_ACCEPT_ERROR', [
                    'bot_id' => $botId,
                    'request_id' => $request->id,
                ], $e);
            }
        }
    }

    /**
     * Publie occasionnellement un message d'ambiance dans le chat d'alliance.
     *
     * @param PlayerService $player
     * @param string $profile
     * @param (callable(string): void)|null $logger
     * @param bool $force
     * @return void
     */
    public function processAllianceChatAmbiance(PlayerService $player, string $profile, callable|null $logger = null, bool $force = false): void
    {
        $botUser = User::find($player->getId());
        if ($botUser === null || $botUser->alliance_id === null) {
            return;
        }

        $allianceId = $botUser->alliance_id;

        // Limiter la fréquence des messages d'ambiance (au maximum 1 message par heure dans l'alliance)
        $recentAllianceMessage = ChatMessage::where('alliance_id', $allianceId)
            ->where('created_at', '>=', Date::now()->subHours(2))
            ->exists();

        if ($recentAllianceMessage && !$force) {
            return;
        }

        // Probabilité d'envoi par cycle pour éviter le spam
        if (!$force && mt_rand(1, 100) > 25) {
            return;
        }

        $ambianceText = $this->generateAllianceAmbiance($profile);

        try {
            $this->chatService->sendAllianceMessage($player->getId(), $allianceId, $ambianceText);

            if ($logger) {
                $logger("   📢 Message d'ambiance posté dans le chat d'alliance : \"{$ambianceText}\"");
            }
        } catch (Throwable $e) {
            $this->logJson('BOT_ALLIANCE_CHAT_ERROR', [
                'bot_id' => $player->getId(),
                'alliance_id' => $allianceId,
            ], $e);
        }
    }

    /**
     * Génère une réponse adaptée en fonction du texte reçu et de la personnalité du bot.
     *
     * @param string $incomingText
     * @param string $profile
     * @param string $senderName
     * @return string
     */
    public function generateReplyContent(string $incomingText, string $profile, string $senderName): string
    {
        $lower = Str::lower($incomingText);

        $isGreeting = Str::contains($lower, ['salut', 'bonjour', 'hello', 'hi', 'yo', 'coucou', 'hey', 'slt', 're']);
        $isTrade = Str::contains($lower, ['ressource', 'metal', 'cristal', 'deut', 'echange', 'échange', 'taux', 'commerce', 'vendre', 'acheter', 'trade', 'buy', 'sell']);
        $isDiplomacy = Str::contains($lower, ['paix', 'pacte', 'nap', 'ami', 'alliance', 'attaqu', 'raid', 'tape pas', 'peace', 'friend', 'guerre']);
        $isThreat = Str::contains($lower, ['noob', 'nul', 'bot', 'detruire', 'détruire', 'exploser', 'defoncer', 'défoncer', 'destroy', 'kill', 'farm']);

        if ($isTrade) {
            return match ($profile) {
                'MINEUR', 'MINEUR_OFFENSIF' => "Salutations {$senderName}. Mes synthétiseurs et mines produisent à plein régime. Je suis toujours ouvert aux échanges de métal/cristal contre du deutérium !",
                'RAIDEUR', 'AGRESSIF' => "Je ne fais pas de troc {$senderName}. Je me sers directement là où les hangars ne sont pas défendus.",
                'SCIENTIFIQUE', 'DEVELOPPEUR' => "Mes projets de recherche consomment d'immenses réserves de deutérium. Un approvisionnement régulier m'intéresse.",
                default => "Bonjour {$senderName}, nous pourrons organiser un convoi commercial dès que nos transporteurs seront disponibles.",
            };
        }

        if ($isDiplomacy) {
            return match ($profile) {
                'MINEUR', 'MINEUR_OFFENSIF' => "La paix et la stabilité économique sont la clé du développement. Mes défenses protègent mes installations.",
                'RAIDEUR', 'AGRESSIF' => "Un pacte ? Tout dépend de la valeur de tes débris. Garde ta flotte sous surveillance, l'espace est impitoyable.",
                'SCIENTIFIQUE', 'DEVELOPPEUR' => "L'avancement technologique nécessite la non-ingérence. Respectons nos frontières respectives.",
                default => "Salutations diplomatiques {$senderName}. Nous privilégions l'entente cordiale avec nos voisins respectueux.",
            };
        }

        if ($isThreat) {
            return match ($profile) {
                'MINEUR', 'MINEUR_OFFENSIF' => "Mes boucliers et batteries de défense sont parés. Tout assaut se soldera par des pertes inutiles.",
                'RAIDEUR', 'AGRESSIF' => "Rendez-vous dans les flammes du combat spatial {$senderName} ! Mes recycleurs sont déjà programmés pour tes coordonnées.",
                'SCIENTIFIQUE', 'DEVELOPPEUR' => "Mes simulations probabilistes évaluent ton taux de réussite tactique à moins de 1.2%.",
                default => "Les provocations ne mènent à rien. Nos flottes sauront répondre si nécessaire.",
            };
        }

        if ($isGreeting) {
            return match ($profile) {
                'MINEUR', 'MINEUR_OFFENSIF' => "Salutations {$senderName} ! Les mines tournent à 100%. Que la prospérité soit avec toi.",
                'RAIDEUR', 'AGRESSIF' => "Salut {$senderName}. Mes flottes sont en patrouille, que me veux-tu ?",
                'SCIENTIFIQUE', 'DEVELOPPEUR' => "Bonjour {$senderName}. Mes laboratoires calculent les constantes astrophysiques du secteur.",
                default => "Salutations commandant {$senderName}, comment se porte ton empire spatial ?",
            };
        }

        return match ($profile) {
            'MINEUR', 'MINEUR_OFFENSIF' => "Message bien reçu {$senderName}. Je retourne à la gestion de mes infrastructures minières.",
            'RAIDEUR', 'AGRESSIF' => "Bien reçu {$senderName}. Reste vigilant dans le secteur galactique.",
            'SCIENTIFIQUE', 'DEVELOPPEUR' => "Transmission enregistrée {$senderName}. Données intégrées aux journaux de bord.",
            default => "Bien reçu {$senderName}. Bonne chance pour le développement de ton empire !",
        };
    }

    /**
     * Génère un message d'ambiance pour le chat d'alliance selon le profil.
     *
     * @param string $profile
     * @return string
     */
    private function generateAllianceAmbiance(string $profile): string
    {
        return match ($profile) {
            'MINEUR', 'MINEUR_OFFENSIF' => "⛏️ Rapport d'extraction : Tous les synthétiseurs et mines tournent à plein régime. N'oubliez pas d'agrandir vos hangars !",
            'RAIDEUR', 'AGRESSIF' => "⚔️ Patrouille spatiale : Scans galactiques actifs dans le secteur. Préparez vos flottes et recycleurs !",
            'SCIENTIFIQUE', 'DEVELOPPEUR' => "🔬 Rapport scientifique : Nouvelles données astrophysiques compilées. Les technologies avancent bien !",
            default => "🛡️ Fédération : Systèmes calmes et sécurisés. Salutations à tous les membres de l'alliance !",
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function logJson(string $eventType, array $data, Throwable|null $exception = null): void
    {
        $logEntry = array_merge([
            'timestamp' => now()->format('Y-m-d H:i:s'),
            'event' => $eventType,
        ], $data);

        if ($exception !== null) {
            $logEntry['exception'] = $exception->getMessage();
        }

        $json = json_encode($logEntry, JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            Log::channel('bots')->info($json);
        }
    }
}
