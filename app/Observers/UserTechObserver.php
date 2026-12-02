<?php

namespace OGame\Observers;

use Cache;
use OGame\Enums\HighscoreTypeEnum;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Highscore;
use OGame\Models\UserTech;
use OGame\Services\HighscoreService;

class UserTechObserver
{
    /**
     * Handle the User tech "created" event.
     */
    public function created(UserTech $userTech): void
    {
        $maxRanks = Highscore::whereHas('player.tech')
            ->selectRaw('
                COALESCE(MAX(general_rank), 0) as general_rank,
                COALESCE(MAX(economy_rank), 0) as economy_rank,
                COALESCE(MAX(research_rank), 0) as research_rank,
                COALESCE(MAX(military_built_rank), 0) as military_built_rank,
                COALESCE(MAX(military_destroyed_rank), 0) as military_destroyed_rank,
                COALESCE(MAX(military_lost_rank), 0) as military_lost_rank,
                COALESCE(MAX(honor_rank), 0) as honor_rank,
                COALESCE(MAX(lifeform_rank), 0) as lifeform_rank,
                COALESCE(MAX(achievements_rank), 0) as achievements_rank
            ')
            ->first();

        Highscore::updateOrCreate(['player_id' => $userTech->user->id], [
            'general' => 0,
            'economy' => 0,
            'research' => 0,
            'military_built' => 0,
            'military_destroyed' => 0,
            'military_lost' => 0,
            'honor_points' => 0,
            'lifeform' => 0,
            'achievements' => (int) ($userTech->user->achievement_points ?? 0),
            'general_rank' => ((int) ($maxRanks->general_rank ?? 0)) + 1,
            'economy_rank' => ((int) ($maxRanks->economy_rank ?? 0)) + 1,
            'research_rank' => ((int) ($maxRanks->research_rank ?? 0)) + 1,
            'military_built_rank' => ((int) ($maxRanks->military_built_rank ?? 0)) + 1,
            'military_destroyed_rank' => ((int) ($maxRanks->military_destroyed_rank ?? 0)) + 1,
            'military_lost_rank' => ((int) ($maxRanks->military_lost_rank ?? 0)) + 1,
            'honor_rank' => ((int) ($maxRanks->honor_rank ?? 0)) + 1,
            'lifeform_rank' => ((int) ($maxRanks->lifeform_rank ?? 0)) + 1,
            'achievements_rank' => ((int) ($maxRanks->achievements_rank ?? 0)) + 1,
        ]);

        // Clear highscore caches.
        Cache::forget('highscore-player-count-0');
        Cache::forget('highscore-player-count-1');

        // Clear specific page cache where the new user score will be.
        $highscoreService = resolve(HighscoreService::class);
        $playerServiceFactory = resolve(PlayerServiceFactory::class);

        $playerService = $playerServiceFactory->make($userTech->user->id);

        foreach (HighscoreTypeEnum::cases() as $type) {
            $highscoreService->setHighscoreType($type->value);

            $currentPlayerRank = $highscoreService->getHighscorePlayerRank($playerService);

            $page = (int) floor($currentPlayerRank / 100) + 1;
            $scoreColumns = match ($type) {
                HighscoreTypeEnum::military => ['military_built', 'military_destroyed', 'military_lost'],
                HighscoreTypeEnum::honor => ['honor_points'],
                default => [$type->name],
            };

            foreach ($scoreColumns as $scoreColumn) {
                Cache::forget(sprintf('highscores-%s-%d-0', $scoreColumn, $page));
                Cache::forget(sprintf('highscores-%s-%d-1', $scoreColumn, $page));
            }
        }
    }
}
