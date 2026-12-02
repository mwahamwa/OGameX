<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Services\HighscoreService;
use OGame\Services\PlayerService;

class HighscoreController extends OGameController
{
    /**
     * Shows the highscore index page
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HighscoreService $highscoreService
     * @return View
     */
    public function index(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        $this->setBodyId('highscore');

        return view('ingame.highscore.index')->with([
            'initialContent' => $this->ajax($request, $player, $highscoreService),
        ]);
    }

    /**
     * Returns highscore AJAX paging content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HighscoreService $highscoreService
     * @return View
     */
    public function ajax(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        // Check if we received category parameter, if so, use it to determine which highscore category to show.
        // 1 = players
        // 2 = alliances
        $category = $request->input('category', '1');
        if (!empty($category)) {
            $category = (int)$category;
        } else {
            $category = 0;
        }

        if ($category == 1) {
            return $this->ajaxPlayer($request, $player, $highscoreService);
        } else {
            return $this->ajaxAlliance($request, $player, $highscoreService);
        }
    }

    /**
     * Returns highscore AJAX paging content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     */
    public function ajaxPlayer(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        // Check if we received type parameter, if so, use it to determine which highscore type to show.
        // 0 = points
        // 1 = economy
        // 2 = research
        // 3 = military (defaults to military_built)
        // 4 = military lost
        // 5 = military built
        // 6 = military destroyed
        // 7 = honour points
        // 8 = lifeforms
        // 20, 21 = trophies / global achievements
        $type = $request->input('type', '0');
        if (!empty($type)) {
            $type = (int)$type;
        } else {
            $type = 0;
        }

        // Map frontend type values to backend type and subcategory
        $militarySubcategory = null;
        if ($type >= 3 && $type <= 6) {
            $militarySubcategory = match ($type) {
                3, 5 => 0, // built (default and explicit)
                6 => 1,    // destroyed
                4 => 2,    // lost
            };
            $highscoreService->setHighscoreType(3, $militarySubcategory);
        } else {
            $highscoreService->setHighscoreType($type);
        }

        $autofocusEnabled = (bool) ($player->getUser()->activate_autofocus ?? true);
        $currentPlayerRank = $highscoreService->getHighscorePlayerRank($player);
        $currentPlayerPage = $this->calculateRankPage($currentPlayerRank);

        // Check if we're searching for a specific player's rank
        $searchRelId = $request->input('searchRelId', null);
        if ($searchRelId && ((int) $searchRelId !== $player->getId() || $autofocusEnabled)) {
            // Get the rank of the searched player
            $searchedPlayer = resolve(PlayerService::class, ['player_id' => (int)$searchRelId]);
            $searchedPlayerRank = $highscoreService->getHighscorePlayerRank($searchedPlayer);
            $page = $this->calculateRankPage($searchedPlayerRank);
        } else {
            // Check if we received a page number, if so, use it instead of the current player rank.
            $page = $request->input('page', null);
            if (!empty($page)) {
                $page = (int)$page;
            } else {
                // Initial page based on autofocus setting:
                // If autofocus is disabled, open at page 1. Otherwise open at current player page.
                $page = $autofocusEnabled ? $currentPlayerPage : 1;
            }
        }

        // Get highscore players content view statically to insert into page.
        return view('ingame.highscore.players_points')->with([
            'highscorePlayers' => $highscoreService->getHighscorePlayers(pageOn: $page),
            'highscorePlayerAmount' => $highscoreService->getHighscorePlayerAmount(),
            'highscoreCurrentPlayerRank' => $currentPlayerRank,
            'highscoreCurrentPlayerPage' => $currentPlayerPage,
            'highscoreCurrentPage' => $page,
            'highscoreCurrentType' => $type,
            'player' => $player,
            'highscoreAdminVisible' => $highscoreService->isAdminVisibleInHighscore(),
            'currentPlayerIsAdmin' => $player->isAdmin(),
        ]);
    }

    /**
     * Returns highscore AJAX paging content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HighscoreService $highscoreService
     * @return View
     */
    public function ajaxAlliance(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        // Check if we received type parameter, if so, use it to determine which highscore type to show.
        // 0 = points
        // 1 = economy
        // 2 = research
        // 3 = military (defaults to military_built)
        // 4 = military lost
        // 5 = military built
        // 6 = military destroyed
        // 7 = honour points
        // 8 = lifeforms
        // 20, 21 = trophies / global achievements
        // Note: Alliance military subcategories default to 'military'
        $type = $request->input('type', '0');
        if (!empty($type)) {
            $type = (int)$type;
        } else {
            $type = 0;
        }

        if ($type >= 3 && $type <= 6) {
            $type = 3;
        } elseif (in_array($type, [7, 20, 21], true)) {
            $type = 0;
        }

        $highscoreService->setHighscoreType($type, null);

        // Current alliance rank (for highlighting purposes)
        $currentAllianceRank = 0;
        $currentAlliancePage = 1;

        $userAllianceId = $player->getUser()->alliance_id;
        if ($userAllianceId) {
            $currentAllianceRank = $highscoreService->getHighscoreAllianceRank($userAllianceId);
            $currentAlliancePage = $this->calculateRankPage($currentAllianceRank);
        }

        // Check if we're searching for a specific alliance's rank
        $searchRelId = $request->input('searchRelId', null);
        if ($searchRelId) {
            // Get the rank of the searched alliance
            $searchedAllianceRank = $highscoreService->getHighscoreAllianceRank((int)$searchRelId);
            $page = $this->calculateRankPage($searchedAllianceRank);
        } else {
            // Check if we received a page number, if so, use it instead of the current alliance rank.
            $page = $request->input('page', null);
            if (!empty($page)) {
                $page = (int)$page;
            } else {
                // Initial page based on current alliance rank (round to the nearest 100 floored).
                $page = $currentAlliancePage;
            }
        }

        // Get highscore alliances content view statically to insert into page.
        return view('ingame.highscore.alliance_points')->with([
            'highscoreAlliances' => $highscoreService->getHighscoreAlliances(pageOn: $page),
            'highscoreAllianceAmount' => $highscoreService->getHighscoreAllianceAmount(),
            'highscoreCurrentAllianceRank' => $currentAllianceRank,
            'highscoreCurrentAlliancePage' => $currentAlliancePage,
            'highscoreCurrentPage' => $page,
            'highscoreCurrentType' => $type,
            'currentUserAllianceId' => $userAllianceId,
            'player' => $player,
        ]);
    }

    /**
     * Calculate 1-based highscore page number for a given 1-based rank.
     */
    private function calculateRankPage(int $rank): int
    {
        return $rank > 0 ? (int) floor(($rank - 1) / 100) + 1 : 1;
    }
}
