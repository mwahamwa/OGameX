<?php

namespace Tests\Feature;

use Modules\Tournaments\Models\TournamentSeason;
use Modules\Tournaments\Services\TournamentService;
use OGame\Services\HighscoreService;
use OGame\Services\PlayerService;
use OGame\Services\UserTitleService;
use Tests\IsolatedAccountTestCase;

class TournamentSeasonTest extends IsolatedAccountTestCase
{
    public function testTournamentSeasonAndScoreTracking(): void
    {
        $tournamentService = resolve(TournamentService::class);
        $player = resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
        $user = $player->getUser();

        TournamentSeason::where('status', 'active')->update(['status' => 'completed']);
        $season = $tournamentService->getCurrentSeason();
        $this->assertNotNull($season);
        $this->assertEquals('active', $season->status);

        // Record activities
        $tournamentService->recordRaid($user, 100000, 50000, 25000);
        $tournamentService->recordDestruction($user, 500000);
        $tournamentService->recordDebrisHarvested($user, 80000, 40000);
        $tournamentService->recordExpedition($user, 200);

        $score = $tournamentService->getUserScore($user, $season);
        $this->assertGreaterThan(0, $score->raid_points);
        $this->assertGreaterThan(0, $score->destruction_points);
        $this->assertGreaterThan(0, $score->debris_points);
        $this->assertEquals(200, $score->expedition_points);
        $this->assertGreaterThan(0, $score->total_score);

        // Leaderboard check
        $leaderboard = $tournamentService->getLeaderboard('total');
        $this->assertNotEmpty($leaderboard);

        // Finalize season and check titles
        $tournamentService->finalizeSeason($season);
        $season->refresh();
        $this->assertEquals('completed', $season->status);

        $titleService = resolve(UserTitleService::class);
        $titles = $titleService->getUserTitles($user);
        $this->assertNotEmpty($titles);

        // Set active title
        $firstTitle = $titles->first();
        $this->assertNotNull($firstTitle);
        $titleService->setActiveTitle($user, $firstTitle->title_key);
        $activeTitle = $titleService->getActiveTitle($user);
        $this->assertNotNull($activeTitle);
        $this->assertEquals($firstTitle->title_key, $activeTitle->title_key);

        // Verify O(1) HighscoreService cache version bump
        $v0 = HighscoreService::getCacheVersion();
        HighscoreService::invalidateCache();
        $this->assertGreaterThan($v0, HighscoreService::getCacheVersion());
    }
}
