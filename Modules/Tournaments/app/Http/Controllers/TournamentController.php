<?php

namespace Modules\Tournaments\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Tournaments\Services\TournamentService;
use OGame\Http\Controllers\OGameController;
use OGame\Services\PlayerService;
use OGame\Services\UserTitleService;

class TournamentController extends OGameController
{
    /**
     * Show the Tournament and Seasonal League page.
     */
    public function index(
        Request $request,
        PlayerService $player,
        TournamentService $tournamentService,
        UserTitleService $userTitleService
    ): View {
        $category = (string) $request->input('category', 'total');
        if (!in_array($category, ['total', 'raids', 'destruction', 'debris', 'expeditions'], true)) {
            $category = 'total';
        }

        $season = $tournamentService->getCurrentSeason();
        $userScore = $tournamentService->getUserScore($player->getUser(), $season);
        $leaderboard = $tournamentService->getLeaderboard($category, 50);
        $unlockedTitles = $userTitleService->getUserTitles($player->getUser());
        $activeTitle = $userTitleService->getActiveTitle($player->getUser());

        return view('tournaments::index', [
            'season' => $season,
            'userScore' => $userScore,
            'leaderboard' => $leaderboard,
            'currentCategory' => $category,
            'unlockedTitles' => $unlockedTitles,
            'activeTitle' => $activeTitle,
            'availableTitles' => UserTitleService::AVAILABLE_TITLES,
        ]);
    }

    /**
     * Set active user title.
     */
    public function selectTitle(
        Request $request,
        PlayerService $player,
        UserTitleService $userTitleService
    ): RedirectResponse|JsonResponse {
        $titleKey = (string) $request->input('title_key');
        $success = $userTitleService->setActiveTitle($player->getUser(), $titleKey);

        if ($request->wantsJson()) {
            return response()->json(['success' => $success]);
        }

        return redirect()->route('tournament.index');
    }
}
