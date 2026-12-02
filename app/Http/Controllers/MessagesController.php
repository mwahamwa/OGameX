<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Models\AllianceMember;
use OGame\Services\BuddyService;
use OGame\Services\MessageService;
use OGame\Services\PlayerService;
use Throwable;

class MessagesController extends OGameController
{
    /**
     * Shows the messages index page.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return View
     */
    public function index(Request $request, MessageService $messageService): View
    {
        $this->setBodyId('messages');

        // Get unread message count for each tab in a single query.
        $unread_messages_count = $messageService->getUnreadMessagesCountGroupedByTab();

        // By default open the "Fleets/Espionage" tab.
        $tabKey = $request->input('tab', 'fleets');
        $subtabKey = $request->input('subtab', 'espionage');
        $page = (int) $request->input('pagination', 1);

        $tabContent = $this->tabContent($messageService, $tabKey, $subtabKey, $page);

        return view('ingame.messages.index')->with([
            'unread_messages_count' => $unread_messages_count,
            'tab_content' => $tabContent,
        ]);
    }

    /**
     * Return tab content based on tab.
     *
     * @param MessageService $messageService
     * @param string $tab
     * @param string $subtab
     * @param int $page
     * @param bool $withSubtab
     * @return View
     */
    protected function tabContent(MessageService $messageService, string $tab, string $subtab = '', int $page = 1, bool $withSubtab = true): View
    {
        $subtab_content = $withSubtab ? $this->subTabContent($messageService, $tab, $subtab, $page) : null;

        switch ($tab) {
            case 'fleets':
                $unread_messages_count = $messageService->getUnreadMessagesCountGroupedBySubTab('fleets');

                return view('ingame.messages.tabs.fleets.tab')->with([
                    'unread_messages_count' => $unread_messages_count,
                    'subtab_content' => $subtab_content,
                ]);
            case 'communication':
                $unread_messages_count = $messageService->getUnreadMessagesCountGroupedBySubTab('communication');

                return view('ingame.messages.tabs.communication.tab')->with([
                    'unread_messages_count' => $unread_messages_count,
                    'subtab_content' => $subtab_content,
                ]);
            case 'economy':
            case 'universe':
            case 'system':
            case 'favorites':
                return view('ingame.messages.tabs.default.tab')->with([
                    'subtab_content' => $subtab_content ?? $this->subTabContent($messageService, $tab, $subtab, $page),
                ]);
            default:
                return view('ingame.messages.tabs.fleets.tab')->with([
                    'unread_messages_count' => $messageService->getUnreadMessagesCountGroupedBySubTab('fleets'),
                    'subtab_content' => $subtab_content,
                ]);
        }
    }

    /**
     * Return subtab content based on tab.
     *
     * @param MessageService $messageService
     * @param string $tab
     * @param string $subtab
     * @param int $page
     * @return View
     */
    protected function subTabContent(MessageService $messageService, string $tab, string $subtab = '', int $page = 1): View
    {
        $result = $messageService->getMessagesForTab($tab, $subtab, $page);

        // Return the correct subtab view based on tab.
        switch ($tab) {
            case 'fleets':
                return view('ingame.messages.tabs.fleets.subtab')->with([
                    'messages' => $result['messages'],
                    'pagination' => $result['pagination'],
                ]);
            default:
                return view('ingame.messages.tabs.default.subtab')->with([
                    'tab' => $tab,
                    'subtab' => $subtab,
                    'messages' => $result['messages'],
                    'pagination' => $result['pagination'],
                ]);
        }
    }

    /**
     * Get messages for specific tab and subtab via AJAX.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return View
     */
    public function ajaxGetTabContents(Request $request, MessageService $messageService): View
    {
        $tabKey = $request->input('tab', 'fleets');
        $subtabKey = $request->input('subtab', '');
        $page = (int) $request->input('pagination', 1);

        // If no subtab is provided, we load the tab template with the default subtab pre-rendered.
        if (empty($subtabKey)) {
            return $this->tabContent($messageService, $tabKey, '', $page, true);
        }

        // Otherwise we load the subtab template.
        return $this->subTabContent($messageService, $tabKey, $subtabKey, $page);
    }

    /**
     * Returns an individual message for a full screen view with pagination context.
     *
     * @param int $messageId
     * @param Request $request
     * @param MessageService $messageService
     * @return View
     */
    public function ajaxGetMessage(int $messageId, Request $request, MessageService $messageService): View
    {
        // Get tab and subtab from request for pagination context
        $tab = $request->input('tab');
        $subtab = $request->input('subtab');

        // Get full message with pagination context
        try {
            $paginationData = $messageService->getMessagePaginationContext($messageId, $tab, $subtab);
        } catch (Throwable) {
            abort(404, 'Message not found.');
        }

        return view('ingame.messages.message')->with([
            'messageId' => $messageId,
            'messageBody' => $paginationData['message']->getBodyFull(),
            'pagination' => $paginationData['pagination'],
        ]);
    }

    /**
     * Render the report sharing overlay for a specific message.
     *
     * @param int $messageId
     * @param MessageService $messageService
     * @param BuddyService $buddyService
     * @param PlayerService $player
     * @return View
     */
    public function shareOverlay(int $messageId, MessageService $messageService, BuddyService $buddyService, PlayerService $player): View
    {
        try {
            $gameMessage = $messageService->getFullMessage($messageId);
        } catch (Throwable) {
            abort(404, 'Message not found.');
        }

        if (!in_array($gameMessage->getKey(), ['espionage_report', 'battle_report'], true)) {
            abort(404, 'Report cannot be shared.');
        }

        $currentUserId = $player->getId();
        $recipientNames = [];

        foreach ($buddyService->getBuddies($currentUserId) as $buddyRequest) {
            $buddyUser = $buddyRequest->sender_user_id === $currentUserId
                ? $buddyRequest->receiver
                : $buddyRequest->sender;
            if ($buddyUser !== null && $buddyUser->id !== $currentUserId) {
                $recipientNames[$buddyUser->username] = true;
            }
        }

        $alliance = $player->getAlliance();
        if ($alliance !== null) {
            $members = AllianceMember::with('user')
                ->where('alliance_id', $alliance->id)
                ->where('user_id', '!=', $currentUserId)
                ->get();
            foreach ($members as $member) {
                if ($member->user !== null) {
                    $recipientNames[$member->user->username] = true;
                }
            }
        }

        $recipients = array_keys($recipientNames);
        sort($recipients, SORT_NATURAL | SORT_FLAG_CASE);

        return view('ingame.messages.share_overlay', [
            'messageId' => $messageId,
            'subject' => $gameMessage->getSubject(),
            'recipients' => $recipients,
        ]);
    }

    /**
     * Handle POST requests for messages which are used for deleting messages and other things.
     *
     * @param Request $request
     * @param MessageService $messageService
     * @return JsonResponse
     */
    public function post(Request $request, MessageService $messageService): JsonResponse
    {
        $messageId = $request->input('messageId');
        $action = (int)$request->input('action');

        // If action is 103, we delete the message.
        if ($action === 103) {
            if ((int)$messageId === -1) {
                $tabid = (int)$request->input('tabid');
                $messageService->deleteMessagesByTabId($tabid);

                return response()->json([
                    'result' => true,
                    'newAjaxToken' => csrf_token(),
                ]);
            }

            $messageService->deleteMessage((int)$messageId);
        }

        // Action 108 appends a personal note/comment to a message or report (#202).
        if ($action === 108) {
            $text = trim((string) $request->input('text', ''));
            if (mb_strlen($text) < 2) {
                return response()->json([
                    'error' => true,
                    'message' => __('t_ingame.messages.too_few_chars'),
                    'newAjaxToken' => csrf_token(),
                ]);
            }

            if (mb_strlen($text) > 2000) {
                return response()->json([
                    'error' => true,
                    'message' => __('t_ingame.messages.comment_too_long'),
                    'newAjaxToken' => csrf_token(),
                ]);
            }

            try {
                $commentData = $messageService->addCommentToMessage((int) $messageId, $text);
            } catch (Throwable) {
                return response()->json([
                    'error' => true,
                    'message' => __('t_ingame.messages.message_not_found'),
                    'newAjaxToken' => csrf_token(),
                ], 404);
            }

            return response()->json([
                'error' => false,
                'message' => __('t_ingame.messages.comment_saved'),
                'commentheader' => $commentData['commentheader'],
                'commentcontent' => $commentData['commentcontent'],
                'commentcount' => $commentData['commentcount'],
                'newAjaxToken' => csrf_token(),
            ]);
        }

        // Action 106 shares an espionage or combat report with selected players.
        if ($action === 106) {
            $rawRecipients = $request->input('empfaenger', []);
            if (!is_array($rawRecipients)) {
                $rawRecipients = [$rawRecipients];
            }
            $text = trim((string) $request->input('text', ''));
            if (mb_strlen($text) > 2000) {
                return response()->json([
                    'error' => true,
                    'message' => __('t_ingame.messages.comment_too_long'),
                    'newAjaxToken' => csrf_token(),
                ], 422);
            }

            try {
                $sharedCount = $messageService->shareMessage(
                    (int) $messageId,
                    array_map(static fn (mixed $v): string => (string) $v, $rawRecipients),
                    $text
                );
            } catch (Throwable $e) {
                return response()->json([
                    'error' => true,
                    'message' => $e->getMessage(),
                    'newAjaxToken' => csrf_token(),
                ], 422);
            }

            return response()->json([
                'error' => false,
                'message' => __('t_ingame.messages.report_shared_success', ['count' => $sharedCount]),
                'shared_count' => $sharedCount,
                'newAjaxToken' => csrf_token(),
            ]);
        }

        // Return JSON response with message ID as key and success as value.
        return response()->json([
            $messageId => true,
            'result' => true,
            'newAjaxToken' => csrf_token(),
        ]);
    }
}
