<?php

namespace Modules\Tournaments\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Tournaments\Models\TournamentScore;
use Modules\Tournaments\Models\TournamentSeason;
use OGame\Models\User;
use OGame\Services\UserTitleService;

class TournamentService
{
    private const ACTIVE_SEASON_CACHE_KEY = 'tournaments:active_season';

    public function __construct(private UserTitleService $userTitleService)
    {
    }

    /**
     * Get or create the currently active tournament season.
     */
    public function getCurrentSeason(): TournamentSeason
    {
        $now = Date::now();
        $cached = Cache::get(self::ACTIVE_SEASON_CACHE_KEY);
        if (is_array($cached) && ($cached['status'] ?? null) === 'active' && isset($cached['ends_at_ts']) && (int) $cached['ends_at_ts'] > $now->timestamp) {
            $hydrated = new TournamentSeason();
            $hydrated->forceFill([
                'id' => (int) $cached['id'],
                'name' => (string) $cached['name'],
                'theme' => (string) $cached['theme'],
                'status' => (string) $cached['status'],
                'starts_at' => Date::createFromTimestamp((int) $cached['starts_at_ts'], (string) config('app.timezone', 'UTC')),
                'ends_at' => Date::createFromTimestamp((int) $cached['ends_at_ts'], (string) config('app.timezone', 'UTC')),
            ]);
            $hydrated->exists = true;
            return $hydrated;
        }

        $activeSeason = TournamentSeason::where('status', 'active')
            ->where('ends_at', '>', $now)
            ->first();

        if ($activeSeason !== null) {
            $this->cacheActiveSeason($activeSeason);
            return $activeSeason;
        }

        // Serialize month-end rollover so concurrent battles/expeditions never create duplicate seasons or titles.
        /** @var TournamentSeason $season */
        $season = Cache::lock('tournament_season_rollover', 30)->block(10, function (): TournamentSeason {
            return DB::transaction(function (): TournamentSeason {
                $now = Date::now();
                $existing = TournamentSeason::where('status', 'active')
                    ->where('ends_at', '>', $now)
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    $this->cacheActiveSeason($existing);
                    return $existing;
                }

                // Close any expired active seasons under row lock
                $expiredSeasons = TournamentSeason::where('status', 'active')
                    ->where('ends_at', '<=', $now)
                    ->lockForUpdate()
                    ->get();

                foreach ($expiredSeasons as $expired) {
                    $this->finalizeSeason($expired);
                }

                $newSeason = new TournamentSeason();
                $newSeason->name = 'Galactic Season ' . $now->format('F Y');
                $newSeason->theme = 'iron_plasma';
                $newSeason->status = 'active';
                $newSeason->starts_at = $now;
                $newSeason->ends_at = $now->copy()->addDays(30);
                $newSeason->save();

                $this->cacheActiveSeason($newSeason);

                return $newSeason;
            }, 5);
        });

        return $season;
    }

    private function cacheActiveSeason(TournamentSeason $season): void
    {
        $ttlSeconds = $season->ends_at !== null
            ? max(1, min(300, (int) Date::now()->diffInSeconds($season->ends_at, false)))
            : 300;
        // Store scalar array only in Valkey (never serialized Eloquent models).
        Cache::put(self::ACTIVE_SEASON_CACHE_KEY, [
            'id' => (int) $season->id,
            'name' => (string) $season->name,
            'theme' => (string) $season->theme,
            'status' => (string) $season->status,
            'starts_at_ts' => $season->starts_at !== null ? (int) $season->starts_at->timestamp : 0,
            'ends_at_ts' => $season->ends_at !== null ? (int) $season->ends_at->timestamp : 0,
        ], $ttlSeconds);
    }

    /**
     * Get or create score entry for a user in the current season without duplicate-key race errors.
     */
    public function getUserScore(User $user, TournamentSeason|null $season = null): TournamentScore
    {
        $season = $season ?? $this->getCurrentSeason();

        $now = Date::now();
        TournamentScore::insertOrIgnore([
            'season_id' => $season->id,
            'user_id' => $user->id,
            'raid_points' => 0,
            'destruction_points' => 0,
            'debris_points' => 0,
            'expedition_points' => 0,
            'total_score' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return TournamentScore::where('season_id', $season->id)
            ->where('user_id', $user->id)
            ->firstOrFail();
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
        Cache::forget(self::ACTIVE_SEASON_CACHE_KEY);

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
