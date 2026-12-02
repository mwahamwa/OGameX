<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use OGame\Factories\GameMessageFactory;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\GameMessages\BattleReport;
use OGame\GameMessages\DefenderEspionageDetected;
use OGame\GameMessages\EspionageReport;
use OGame\GameMessages\FleetLostContact;
use OGame\GameMessages\WelcomeMessage;
use OGame\Models\BattleReport as BattleReportModel;
use OGame\Models\EspionageReport as EspionageReportModel;
use OGame\Models\Message;
use OGame\Models\User;
use RuntimeException;

/**
 * Class MessageService.
 *
 * Message Service.
 *
 * @package OGame\Services
 */
class MessageService
{
    /**
     * Define tab and subtab structure.
     *
     * @var array<string, array<string>> $tabs
     */
    private array $tabs = [
        'fleets' => [
            'espionage',
            'combat_reports',
            'expeditions',
            'transport',
            'other',
        ],
        'communication' => [
            'messages',
            'information',
        ],
        'economy' => [
            'economy',
        ],
        'universe' => [
            'universe',
        ],
        'system' => [
            'system',
        ],
        'favorites' => [
            'favorites',
        ],
    ];

    /**
     * MessageService constructor.
     */
    public function __construct(
        /**
         * The PlayerService object.
         */
        private PlayerService $player
    ) {
    }

    /**
     * Sends a system message to a player by using a template and passing params.
     *
     * @param PlayerService $player
     * @param class-string<GameMessage> $gameMessageClass
     * @param array<string,mixed> $params
     * @return void
     */
    public function sendSystemMessageToPlayer(PlayerService $player, string $gameMessageClass, array $params): void
    {
        // For bots, only persist messages they actually need for AI decisions (e.g. DefenderEspionageDetected).
        // Flavor messages (fleet return, transport, expeditions, harvesting) waste database IO and cause high lock contention.
        if ($player->getUser()->is_bot && $gameMessageClass !== DefenderEspionageDetected::class) {
            return;
        }

        // Ensure the provided class is a subclass of GameMessage
        if (!is_subclass_of($gameMessageClass, GameMessage::class)) {
            throw new InvalidArgumentException('Invalid game message class: ' . $gameMessageClass);
        }

        /** @var GameMessage $gameMessage */
        $gameMessage = resolve($gameMessageClass, ['message' => new Message()]);

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->params = $params;
        $message->save();
    }

    /**
     * Sends an espionage report message to a player with a specific espionage report.
     *
     * @param PlayerService $player
     * @param int $espionageReportId
     * @return Message The created message.
     */
    public function sendEspionageReportMessageToPlayer(PlayerService $player, int $espionageReportId): Message
    {
        if (!EspionageReportModel::where('id', $espionageReportId)->exists()) {
            throw new RuntimeException("Cannot create espionage report message: report {$espionageReportId} does not exist.");
        }

        try {
            $gameMessage = resolve(EspionageReport::class);
        } catch (Exception) {
            throw new RuntimeException('Could not create espionage report message.');
        }

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->espionage_report_id = $espionageReportId;
        $message->save();

        return $message;
    }

    /**
     * Sends a battle report message to a player with a specific battle report.
     *
     * @param PlayerService $player
     * @param int $battleReportId
     * @return Message The created message.
     */
    public function sendBattleReportMessageToPlayer(PlayerService $player, int $battleReportId): Message
    {
        if (!BattleReportModel::where('id', $battleReportId)->exists()) {
            throw new RuntimeException("Cannot create battle report message: report {$battleReportId} does not exist.");
        }

        try {
            $gameMessage = resolve(BattleReport::class);
        } catch (Exception) {
            throw new RuntimeException('Could not create battle report message.');
        }

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->battle_report_id = $battleReportId;
        $message->save();

        return $message;
    }

    /**
     * Sends a fleet lost contact message to a player.
     *
     * @param PlayerService $player
     * @param string $coordinates
     * @return Message The created message.
     */
    public function sendFleetLostContactMessageToPlayer(PlayerService $player, string $coordinates): Message
    {
        if ($player->getUser()->is_bot) {
            return new Message();
        }

        try {
            $gameMessage = resolve(FleetLostContact::class);
        } catch (Exception) {
            throw new RuntimeException('Could not create fleet lost contact message.');
        }

        $message = new Message();
        $message->user_id = $player->getId();
        $message->key = $gameMessage->getKey();
        $message->params = ['coordinates' => $coordinates];
        $message->save();

        return $message;
    }

    /**
     * Sends a welcome message to the current player.
     *
     * @return void
     */
    public function sendWelcomeMessage(): void
    {
        $this->sendSystemMessageToPlayer($this->player, WelcomeMessage::class, ['player' => '[player]' . $this->player->getId() . '[/player]']);
    }

    /**
     * Load messages for a specific tab/subtab with pagination.
     *
     * @param string $tab
     * @param string $subtab
     * @param int $page
     * @return array{messages: GameMessage[], pagination: array{currentPage: int, totalPages: int, totalCount: int, perPage: int}}
     */
    public function getMessagesForTab(string $tab, string $subtab, int $page = 1): array
    {
        // If subtab is empty, we use the first subtab of the tab.
        if (empty($subtab)) {
            $subtab = $this->tabs[$tab][0];
        }

        // Get all messages of user where type is in the tab and subtab array. Order by created_at desc.
        $messageKeys = GameMessageFactory::GetGameMessageKeysByTab($tab, $subtab);

        // Use Laravel's paginate() method for automatic pagination handling
        $paginator = Message::where('user_id', $this->player->getId())
            ->whereIn('key', $messageKeys)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10, ['*'], 'page', $page);

        // Convert messages to GameMessage objects.
        $gameMessages = [];
        $viewedMessageIds = [];
        foreach ($paginator->items() as $message) {
            $gameMessages[] = GameMessageFactory::createGameMessage($message);
            if (!$message->viewed) {
                $viewedMessageIds[] = $message->id;
            }
        }

        // When the messages are loaded, mark them as viewed in a single atomic update.
        if (!empty($viewedMessageIds)) {
            retry(3, static function () use ($viewedMessageIds): void {
                Message::whereIn('id', $viewedMessageIds)->update(['viewed' => 1]);
            }, 50);
        }

        return [
            'messages' => $gameMessages,
            'pagination' => [
                'currentPage' => $paginator->currentPage(),
                'totalPages' => $paginator->lastPage(),
                'totalCount' => $paginator->total(),
                'perPage' => $paginator->perPage(),
            ],
        ];
    }

    /**
     * Get an individual message for the current player to be shown in a full screen overlay view.
     *
     * @param int $messageId
     * @return GameMessage
     */
    public function getFullMessage(int $messageId): GameMessage
    {
        $message = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->first();

        if ($message === null) {
            throw new RuntimeException('Message not found.');
        }

        return GameMessageFactory::createGameMessage($message);
    }

    /**
     * Get total unread message count for current player.
     *
     * @return int
     */
    public function getUnreadMessagesCount(): int
    {
        return Message::where('user_id', $this->player->getId())
            ->where('viewed', 0)
            ->count();
    }

    /**
     * Get unread message counts for all tabs in a single aggregated query.
     *
     * @return array<string, int>
     */
    public function getUnreadMessagesCountGroupedByTab(): array
    {
        $unreadPerKey = Message::where('user_id', $this->player->getId())
            ->where('viewed', 0)
            ->groupBy('key')
            ->selectRaw('messages.key, count(*) as count')
            ->pluck('count', 'key')
            ->toArray();

        $tabs = ['fleets', 'communication', 'economy', 'universe', 'system', 'favorites'];
        $counts = [];

        foreach ($tabs as $tab) {
            $keys = GameMessageFactory::GetGameMessageKeysByTab($tab);
            $tabCount = 0;
            foreach ($keys as $key) {
                if (isset($unreadPerKey[$key])) {
                    $tabCount += (int)$unreadPerKey[$key];
                }
            }
            $counts[$tab] = $tabCount;
        }

        return $counts;
    }

    /**
     * Get unread message counts for all subtabs of a given tab in a single aggregated query.
     *
     * @param string $tab
     * @return array<string, int>
     */
    public function getUnreadMessagesCountGroupedBySubTab(string $tab): array
    {
        $subtabs = match ($tab) {
            'fleets' => ['espionage', 'combat_reports', 'expeditions', 'transport', 'other'],
            'communication' => ['messages', 'information'],
            default => [],
        };

        if (empty($subtabs)) {
            return [];
        }

        $allKeysForTab = GameMessageFactory::GetGameMessageKeysByTab($tab);
        if (empty($allKeysForTab)) {
            return array_fill_keys($subtabs, 0);
        }

        $unreadPerKey = Message::where('user_id', $this->player->getId())
            ->where('viewed', 0)
            ->whereIn('key', $allKeysForTab)
            ->groupBy('key')
            ->selectRaw('messages.key, count(*) as count')
            ->pluck('count', 'key')
            ->toArray();

        $counts = [];
        foreach ($subtabs as $subtab) {
            $keys = GameMessageFactory::GetGameMessageKeysByTab($tab, $subtab);
            $subtabCount = 0;
            foreach ($keys as $key) {
                if (isset($unreadPerKey[$key])) {
                    $subtabCount += (int)$unreadPerKey[$key];
                }
            }
            $counts[$subtab] = $subtabCount;
        }

        return $counts;
    }

    /**
     * Get total unread message count for a specific tab.
     *
     * @param string $tab
     * @return int
     */
    public function getUnreadMessagesCountForTab(string $tab): int
    {
        // Get all keys for the tab.
        $messageKeys = GameMessageFactory::GetGameMessageKeysByTab($tab);

        return Message::where('user_id', $this->player->getId())
            ->whereIn('key', $messageKeys)
            ->where('viewed', 0)
            ->count();
    }

    /**
     * Get total unread message count for a specific tab/subtab.
     *
     * @param string $tab
     * @param string $subtab
     * @return int
     */
    public function getUnreadMessagesCountForSubTab(string $tab, string $subtab): int
    {
        // Get all keys for the subtab.
        $messageKeys = GameMessageFactory::GetGameMessageKeysByTab($tab, $subtab);

        return Message::where('user_id', $this->player->getId())
            ->whereIn('key', $messageKeys)
            ->where('viewed', 0)
            ->count();
    }

    /**
     * Deletes a message for the current player.
     *
     * @param int $messageId
     * @return void
     */
    public function deleteMessage(int $messageId): void
    {
        retry(3, function () use ($messageId): void {
            Message::where('id', $messageId)
                ->where('user_id', $this->player->getId())
                ->delete();
        }, 50);
    }

    /**
     * Deletes all messages in a specific tab and optional subtab for the current player.
     *
     * @param string $tab
     * @param string|null $subtab
     * @return int Number of deleted messages.
     */
    public function deleteMessagesByTab(string $tab, string|null $subtab = null): int
    {
        $messageKeys = GameMessageFactory::GetGameMessageKeysByTab($tab, $subtab);

        if (empty($messageKeys)) {
            return 0;
        }

        return retry(3, function () use ($messageKeys): int {
            return Message::where('user_id', $this->player->getId())
                ->whereIn('key', $messageKeys)
                ->delete();
        }, 50);
    }

    /**
     * Deletes all messages in a tab identified by its numeric tab ID.
     *
     * @param int $tabId
     * @return int Number of deleted messages.
     */
    public function deleteMessagesByTabId(int $tabId): int
    {
        $tabIdMap = [
            // Fleets subtabs
            20 => ['tab' => 'fleets', 'subtab' => 'espionage'],
            21 => ['tab' => 'fleets', 'subtab' => 'combat_reports'],
            22 => ['tab' => 'fleets', 'subtab' => 'expeditions'],
            23 => ['tab' => 'fleets', 'subtab' => 'transport'],
            24 => ['tab' => 'fleets', 'subtab' => 'other'],

            // Communication subtabs
            10 => ['tab' => 'communication', 'subtab' => 'messages'],
            14 => ['tab' => 'communication', 'subtab' => 'information'],

            // Main tabs
            1 => ['tab' => 'communication', 'subtab' => null],
            2 => ['tab' => 'fleets', 'subtab' => null],
            3 => ['tab' => 'economy', 'subtab' => null],
            4 => ['tab' => 'system', 'subtab' => null],
            5 => ['tab' => 'universe', 'subtab' => null],
            6 => ['tab' => 'favorites', 'subtab' => null],
        ];

        if (!isset($tabIdMap[$tabId])) {
            return 0;
        }

        return $this->deleteMessagesByTab($tabIdMap[$tabId]['tab'], $tabIdMap[$tabId]['subtab']);
    }

    /**
     * Get an individual message with pagination context for navigation in full screen overlay.
     *
     * @param int $messageId
     * @param string|null $tab
     * @param string|null $subtab
     * @return array{message: GameMessage, pagination: array{currentIndex: int, totalCount: int, firstId: int|null, prevId: int|null, nextId: int|null, lastId: int|null, tab: string, subtab: string}}
     */
    public function getMessagePaginationContext(int $messageId, string|null $tab = null, string|null $subtab = null): array
    {
        // Get the current message first
        $currentMessage = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->first();

        if ($currentMessage === null) {
            throw new RuntimeException('Message not found.');
        }

        // If tab/subtab not provided, determine from the message key
        $gameMessage = GameMessageFactory::createGameMessage($currentMessage);
        if ($tab === null) {
            $tab = $gameMessage->getTab();
        }
        if ($subtab === null) {
            $subtab = $gameMessage->getSubtab();
        }

        // Get all message IDs for this subtab, ordered by created_at DESC then id DESC (newest first, consistent ordering)
        $messageKeys = GameMessageFactory::GetGameMessageKeysByTab($tab, $subtab);
        $allMessageIds = Message::where('user_id', $this->player->getId())
            ->whereIn('key', $messageKeys)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->pluck('id')
            ->toArray();

        $totalCount = count($allMessageIds);
        $currentIndexRaw = array_search($messageId, $allMessageIds, true);

        // If message not found in the list (shouldn't happen), default to first position
        if ($currentIndexRaw === false) {
            $currentIndexRaw = 0;
        }

        $currentIndex = (int) $currentIndexRaw;

        // Calculate navigation IDs (1-based index for display)
        $firstId = $totalCount > 0 ? $allMessageIds[0] : null;
        $lastId = $totalCount > 0 ? $allMessageIds[$totalCount - 1] : null;
        $prevId = $currentIndex > 0 ? $allMessageIds[$currentIndex - 1] : null;
        $nextId = ($currentIndex < ($totalCount - 1)) ? $allMessageIds[$currentIndex + 1] : null;

        // Mark the current message as viewed
        $currentMessage->viewed = 1;
        retry(3, static fn () => $currentMessage->save(), 50);

        return [
            'message' => $gameMessage,
            'pagination' => [
                'currentIndex' => $currentIndex + 1, // 1-based for display
                'totalCount' => $totalCount,
                'firstId' => $firstId,
                'prevId' => $prevId,
                'nextId' => $nextId,
                'lastId' => $lastId,
                'tab' => $tab,
                'subtab' => $subtab,
            ],
        ];
    }

    /**
     * Append a personal note/comment to a message belonging to the current player (#202).
     *
     * @return array{commentheader: string, commentcontent: string, commentcount: int}
     */
    public function addCommentToMessage(int $messageId, string $text): array
    {
        $message = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->first();

        if ($message === null) {
            throw new RuntimeException('Message not found.');
        }

        $author = $this->player->getUsername(false);
        $formattedDate = Date::now()->format('d.m.Y H:i:s');

        $params = is_array($message->params) ? $message->params : [];
        $comments = is_array($params['comments'] ?? null) ? $params['comments'] : [];
        $comments[] = [
            'author' => $author,
            'date' => $formattedDate,
            'text' => $text,
        ];
        $params['comments'] = $comments;
        $message->params = $params;
        retry(3, static fn () => $message->save(), 50);

        if ($message->espionage_report_id !== null) {
            $espionageReport = EspionageReportModel::find($message->espionage_report_id);
            if ($espionageReport !== null) {
                $playerInfo = is_array($espionageReport->player_info) ? $espionageReport->player_info : [];
                $playerInfo['comments'] = $comments;
                $espionageReport->player_info = $playerInfo;
                retry(3, static fn () => $espionageReport->save(), 50);
            }
        }

        return [
            'commentheader' => '<span class="msg_sender">' . e($author) . '</span> <span class="msg_date">' . e($formattedDate) . '</span>',
            'commentcontent' => nl2br(e($text)),
            'commentcount' => count($comments),
        ];
    }

    /**
     * Share an espionage or battle report message with one or more target players.
     *
     * @param int $messageId
     * @param array<int, string> $recipientUsernames
     * @param string $comment
     * @return int Number of recipients that received the shared report.
     */
    public function shareMessage(int $messageId, array $recipientUsernames, string $comment = ''): int
    {
        $sourceMessage = Message::where('id', $messageId)
            ->where('user_id', $this->player->getId())
            ->first();

        if ($sourceMessage === null) {
            throw new RuntimeException(__('t_ingame.messages.message_not_found'));
        }

        if ($sourceMessage->espionage_report_id === null && $sourceMessage->battle_report_id === null) {
            throw new InvalidArgumentException(__('t_ingame.messages.share_not_supported'));
        }

        $cleanNames = array_values(array_unique(array_filter(array_map(
            static fn (mixed $name): string => trim((string) $name),
            $recipientUsernames
        ), static fn (string $name): bool => $name !== '')));

        if (empty($cleanNames)) {
            throw new InvalidArgumentException(__('t_ingame.messages.share_no_recipients'));
        }

        $recipients = User::whereIn('username', $cleanNames)
            ->where('id', '!=', $this->player->getId())
            ->get();

        if ($recipients->isEmpty()) {
            throw new InvalidArgumentException(__('t_ingame.messages.share_no_valid_recipients'));
        }

        $senderName = $this->player->getUsername(false);
        $params = [
            'shared_by' => $senderName,
        ];
        $trimmedComment = trim($comment);
        if ($trimmedComment !== '') {
            $params['comments'] = [
                [
                    'author' => $senderName,
                    'date' => Date::now()->format('d.m.Y H:i:s'),
                    'text' => $trimmedComment,
                ],
            ];
        }

        $sharedCount = 0;
        foreach ($recipients as $recipient) {
            $shared = new Message();
            $shared->user_id = $recipient->id;
            $shared->sender_user_id = $this->player->getId();
            $shared->key = $sourceMessage->key;
            $shared->espionage_report_id = $sourceMessage->espionage_report_id;
            $shared->battle_report_id = $sourceMessage->battle_report_id;
            $shared->params = $params;
            $shared->save();
            $sharedCount++;
        }

        return $sharedCount;
    }
}
