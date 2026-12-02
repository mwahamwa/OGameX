<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\View\View;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Highscore;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\AchievementService;
use OGame\Services\PlayerService;
use OGame\Services\UserTitleService;

class ProfileController extends OGameController
{
    /**
     * Shows current user's profile.
     */
    public function index(
        Request $request,
        PlayerService $player,
        AchievementService $achievementService,
        UserTitleService $userTitleService
    ): View {
        return $this->renderProfile($player->getUser(), $player, $achievementService, $userTitleService, true);
    }

    /**
     * Shows public profile of a specific user.
     */
    public function show(
        int $id,
        Request $request,
        PlayerService $player,
        PlayerServiceFactory $playerServiceFactory,
        AchievementService $achievementService,
        UserTitleService $userTitleService
    ): View {
        $targetUser = User::find($id);
        if ($targetUser === null) {
            abort(404, (string) __('t_profile.player_not_found'));
        }

        $isOwnProfile = ($player->getId() === $targetUser->id);
        return $this->renderProfile($targetUser, $player, $achievementService, $userTitleService, $isOwnProfile);
    }

    /**
     * Sets active title for the logged-in user.
     */
    public function setTitle(
        Request $request,
        PlayerService $player,
        UserTitleService $userTitleService
    ): JsonResponse {
        $titleKey = (string) $request->input('title_key', '');
        $user = $player->getUser();

        $success = $userTitleService->setActiveTitle($user, $titleKey);

        return response()->json([
            'success' => $success,
            'message' => $success ? __('t_profile.title_updated_success') : __('t_profile.title_locked'),
        ]);
    }

    /**
     * Sets avatar badge for the logged-in user.
     */
    public function setBadge(
        Request $request,
        PlayerService $player
    ): JsonResponse {
        $badge = (string) $request->input('badge', 'commander');
        $validBadges = ['commander', 'admiral', 'emperor', 'scavenger', 'warlord', 'explorer', 'scientist', 'miner'];

        if (!in_array($badge, $validBadges, true)) {
            return response()->json(['success' => false, 'message' => __('t_profile.badge_invalid')]);
        }

        $user = $player->getUser();
        $user->avatar_badge = $badge;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => __('t_profile.badge_updated_success'),
        ]);
    }

    /**
     * Render the profile view.
     */
    private function renderProfile(
        User $targetUser,
        PlayerService $player,
        AchievementService $achievementService,
        UserTitleService $userTitleService,
        bool $isOwnProfile
    ): View {
        $this->setBodyId('playerProfile');

        $achievements = $achievementService->getUserAchievements($targetUser);
        $summary = $achievementService->getSummary($targetUser);
        $activeTitle = $userTitleService->getActiveTitle($targetUser);
        $unlockedTitles = $userTitleService->getUserTitles($targetUser);

        // Group achievements by category
        $categorizedAchievements = [];
        foreach (AchievementService::CATEGORIES as $catKey => $catInfo) {
            $categorizedAchievements[$catKey] = [
                'name' => Lang::has('t_achievements.categories.' . $catKey) ? (string) __('t_achievements.categories.' . $catKey) : $catInfo['name'],
                'icon' => $catInfo['icon'],
                'items' => array_filter($achievements, fn ($item) => $item['category'] === $catKey),
            ];
        }

        // Highscore record
        $highscore = Highscore::where('player_id', $targetUser->id)->first();

        // Planet counts
        $planetCount = Planet::where('user_id', $targetUser->id)->where('planet_type', 1)->where('destroyed', 0)->count();
        $moonCount = Planet::where('user_id', $targetUser->id)->where('planet_type', 3)->where('destroyed', 0)->count();

        return view('ingame.profile.index', [
            'targetUser' => $targetUser,
            'isOwnProfile' => $isOwnProfile,
            'activeTitle' => $activeTitle,
            'unlockedTitles' => $unlockedTitles,
            'categorizedAchievements' => $categorizedAchievements,
            'summary' => $summary,
            'highscore' => $highscore,
            'planetCount' => $planetCount,
            'moonCount' => $moonCount,
        ]);
    }
}
