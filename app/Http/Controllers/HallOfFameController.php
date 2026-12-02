<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\GameMessages\BattleReport as BattleReportMessage;
use OGame\Models\HallOfFameEntry;
use OGame\Models\Message;
use OGame\Services\CombatStatisticsService;
use OGame\Services\HallOfFameService;
use OGame\Services\PlayerService;
use Throwable;

class HallOfFameController extends OGameController
{
    /**
     * Show the Hall of Fame & Combat Statistics page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HallOfFameService $hofService
     * @param CombatStatisticsService $combatStatsService
     * @return View
     */
    public function index(
        Request $request,
        PlayerService $player,
        HallOfFameService $hofService,
        CombatStatisticsService $combatStatsService
    ): View {
        $filter = (string) $request->input('filter', 'all');
        if (!in_array($filter, ['all', 'month', 'solo', 'acs', 'moon', 'mine'], true)) {
            $filter = 'all';
        }

        $tab = (string) $request->input('tab', 'hof');
        if (!in_array($tab, ['hof', 'stats'], true)) {
            $tab = 'hof';
        }

        $userId = $player->getId();
        $entries = $hofService->getTopBattles($filter, 50, $userId);
        $userStats = $combatStatsService->getUserCombatSummary($userId);

        return view('ingame.halloffame.index', [
            'entries' => $entries,
            'userStats' => $userStats,
            'currentFilter' => $filter,
            'activeTab' => $tab,
            'minThreshold' => $hofService->getMinimumUnitsThreshold(),
        ]);
    }

    /**
     * View a specific Hall of Fame entry.
     *
     * @param int $id
     * @param PlayerService $player
     * @return View
     */
    public function show(int $id, PlayerService $player): View
    {
        $entry = HallOfFameEntry::with('battleReport')->findOrFail($id);

        $battleReportHtml = null;
        if ($entry->battle_report_id) {
            $dummyMessage = new Message();
            $dummyMessage->battle_report_id = $entry->battle_report_id;
            $dummyMessage->key = 'battle_report';
            $dummyMessage->user_id = $player->getId();
            try {
                $gameMessage = resolve(BattleReportMessage::class, ['message' => $dummyMessage]);
                $battleReportHtml = $gameMessage->getBodyFull();
            } catch (Throwable) {
                $battleReportHtml = null;
            }
        }

        return view('ingame.halloffame.show', [
            'entry' => $entry,
            'report' => $entry->battleReport,
            'battleReportHtml' => $battleReportHtml,
        ]);
    }
}
