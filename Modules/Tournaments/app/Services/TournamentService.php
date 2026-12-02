<?php

namespace Modules\Tournaments\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Modules\Tournaments\Models\TournamentScore;
use Modules\Tournaments\Models\TournamentSeason;
use OGame\Models\User;
use OGame\Services\UserTitleService;

class TournamentService
{
    public function __construct(private UserTitleService $userTitleService)
    {
    }

    /**
     * Get or create the currently active tournament season.
     */
    public function getCurrentSeason(): TournamentSeason
    {
        $activeSeason = TournamentSeason::where('status', 'active')
            ->where('ends_at', '>', Date::now())
            ->first();

        if ($activeSeason !== null) {
            return $activeSeason;
        }

        // Close any expired seasons
        TournamentSeason::where('status', 'active')
            ->where('ends_at', '<=', Date::now())
            ->each(function (TournamentSeason $season) {
                $this->finalizeSeason($season);
            });

        // Create new season
        $newSeason = new TournamentSeason();
        $newSeason->name = 'Galactic Season ' . Date::now()->format('F Y');
        $newSeason->theme = 'iron_plasma';
        $newSeason->status = 'active';
        $newSeason->starts_at = Date::now();
        $newSeason->ends_at = Date::now()->addDays(30);
        $newSeason->save();

        return $newSeason;
    }

    /**
     * Get or create score entry for a user in the current season.
     */
    public function getUserScore(User $user, TournamentSeason|null $season = null): TournamentScore
    {
        $season = $season ?? $this->getCurrentSeason();

        $score = TournamentScore::firstOrCreate(
            ['season_id' => $season->id, 'user_id' => $user->id],
            [
                'raid_points' => 0,
                'destruction_points' => 0,
                'debris_points' => 0,
                'expedition_points' => 0,
                'total_score' => 0,
            ]
        );

        return $score;
    }

    /**
     * Record raided resources.
     */
    public function recordRaid(User $user, float $metal, float $crystal, float $deuterium): void
    {
        $score = $this->getUserScore($user);
        $gainedPoints = (int) round(($metal + $crystal * 1.5 + $deuterium * 2.0) / 1000);
        if ($gainedPoints <= 0) {
            return;
        }

        retry(3, function () use ($score, $gainedPoints): void {
            TournamentScore::where('id', $score->id)->incrementEach([
                'raid_points' => $gainedPoints,
                'total_score' => $gainedPoints,
            ]);
        }, 50);
    }

    /**
     * Record military destruction points.
     */
    public function recordDestruction(User $user, int $destructionUnits): void
    {
        $score = $this->getUserScore($user);
        $gainedPoints = (int) round($destructionUnits / 1000);
        if ($gainedPoints <= 0) {
            return;
        }

        retry(3, function () use ($score, $gainedPoints): void {
            TournamentScore::where('id', $score->id)->incrementEach([
                'destruction_points' => $gainedPoints,
                'total_score' => $gainedPoints,
            ]);
        }, 50);
    }

    /**
     * Record harvested debris.
     */
    public function recordDebrisHarvested(User $user, float $metal, float $crystal): void
    {
        $score = $this->getUserScore($user);
        $gainedPoints = (int) round(($metal + $crystal * 1.5) / 1000);
        if ($gainedPoints <= 0) {
            return;
        }

        retry(3, function () use ($score, $gainedPoints): void {
            TournamentScore::where('id', $score->id)->incrementEach([
                'debris_points' => $gainedPoints,
                'total_score' => $gainedPoints,
            ]);
        }, 50);
    }

    /**
     * Record completed expedition.
     */
    public function recordExpedition(User $user, int $points = 100): void
    {
        $score = $this->getUserScore($user);
        retry(3, function () use ($score, $points): void {
            TournamentScore::where('id', $score->id)->incrementEach([
                'expedition_points' => $points,
                'total_score' => $points,
            ]);
        }, 50);
    }

    /**
     * Get season leaderboard for a given category.
     *
     * @return Collection<int, TournamentScore>
     */
    public function getLeaderboard(string $category = 'total', int $limit = 50): Collection
    {
        $season = $this->getCurrentSeason();
        $column = match ($category) {
            'raids' => 'raid_points',
            'destruction' => 'destruction_points',
            'debris' => 'debris_points',
            'expeditions' => 'expedition_points',
            default => 'total_score',
        };

        return TournamentScore::with('user')
            ->where('season_id', $season->id)
            ->where($column, '>', 0)
            ->orderByDesc($column)
            ->limit($limit)
            ->get();
    }

    /**
     * Finalize season and award titles.
     */
    public function finalizeSeason(TournamentSeason $season): void
    {
        $season->status = 'completed';
        $season->save();

        // 1st place Total Score -> scourge_of_the_void
        $topTotal = TournamentScore::where('season_id', $season->id)->orderByDesc('total_score')->first();
        if ($topTotal && $topTotal->user) {
            $this->userTitleService->awardTitle($topTotal->user, 'scourge_of_the_void', $season);
        }

        // 1st place Destruction -> warlord
        $topDestruction = TournamentScore::where('season_id', $season->id)->orderByDesc('destruction_points')->first();
        if ($topDestruction && $topDestruction->user) {
            $this->userTitleService->awardTitle($topDestruction->user, 'warlord', $season);
        }

        // 1st place Raids -> apex_raider
        $topRaid = TournamentScore::where('season_id', $season->id)->orderByDesc('raid_points')->first();
        if ($topRaid && $topRaid->user) {
            $this->userTitleService->awardTitle($topRaid->user, 'apex_raider', $season);
        }

        // 1st place Debris -> grand_harvester
        $topDebris = TournamentScore::where('season_id', $season->id)->orderByDesc('debris_points')->first();
        if ($topDebris && $topDebris->user) {
            $this->userTitleService->awardTitle($topDebris->user, 'grand_harvester', $season);
        }

        // 1st place Expeditions -> celestial_explorer
        $topExpeditions = TournamentScore::where('season_id', $season->id)->orderByDesc('expedition_points')->first();
        if ($topExpeditions && $topExpeditions->user) {
            $this->userTitleService->awardTitle($topExpeditions->user, 'celestial_explorer', $season);
        }

        // Podium top 3 total -> champion_of_the_stars
        TournamentScore::where('season_id', $season->id)->orderByDesc('total_score')->limit(3)->get()->each(function ($score) use ($season) {
            if ($score->user) {
                $this->userTitleService->awardTitle($score->user, 'champion_of_the_stars', $season);
            }
        });
    }
}
