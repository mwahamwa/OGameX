<?php

namespace OGame\Console\Commands\Scheduler;

use Cache;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OGame\Enums\HighscoreTypeEnum;
use OGame\Enums\MilitaryHighscoreTypeEnum;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\SettingsService;

#[Description('Generates Highscore rank data for players and alliances')]
#[Signature('ogamex:scheduler:generate-highscore-ranks')]
class GenerateHighscoreRanks extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SettingsService $settingsService): void
    {
        $adminVisible = $settingsService->highscoreAdminVisible();

        foreach (HighscoreTypeEnum::cases() as $type) {
            if ($type === HighscoreTypeEnum::military) {
                foreach (MilitaryHighscoreTypeEnum::cases() as $militaryType) {
                    $this->updatePlayerRankCustom('military_' . $militaryType->name, 'military_' . $militaryType->name . '_rank', $adminVisible);
                }
            } else {
                $scoreColumn = $type === HighscoreTypeEnum::honor ? 'honor_points' : $type->name;
                $rankColumn = $type->name . '_rank';
                $this->updatePlayerRankCustom($scoreColumn, $rankColumn, $adminVisible);
            }

            if ($type !== HighscoreTypeEnum::honor && $type !== HighscoreTypeEnum::achievements) {
                $this->updateAllianceRank($type);
            }
        }

        // Clear highscore cache so changes are reflected immediately
        $this->clearHighscoreCache();
        $this->info("\nHighscore cache cleared.");
    }

    /**
     * Clear all highscore-related cache entries.
     */
    private function clearHighscoreCache(): void
    {
        // Clear player count cache for both admin visible states
        Cache::forget('highscore-player-count-0');
        Cache::forget('highscore-player-count-1');

        // Clear alliance count cache
        Cache::forget('highscore-alliance-count');

        // Clear highscore list cache for all types and pages
        $cacheKeys = ['general', 'economy', 'research', 'military_built', 'military_destroyed', 'military_lost', 'honor', 'honor_points', 'lifeform', 'achievements'];
        foreach ($cacheKeys as $key) {
            for ($page = 1; $page <= 100; $page++) {
                Cache::forget(sprintf('highscores-%s-%d-0', $key, $page));
                Cache::forget(sprintf('highscores-%s-%d-1', $key, $page));
                Cache::forget(sprintf('alliance-highscores-%s-%d', $key, $page));
            }
        }
    }

    private function updatePlayerRankCustom(string $scoreColumn, string $rankColumn, bool $adminVisible): void
    {
        $this->info("\nUpdating player highscore ranks for $scoreColumn ($rankColumn)...");

        // Set Legor's rank to 0 (Legor is excluded from highscore, ranked players start at 1)
        $legor = User::where('username', 'Legor')->first();
        if ($legor) {
            Highscore::where('player_id', $legor->id)->update([$rankColumn => 0]);
        }

        // Set admin users' ranks to 0 if admins are excluded from highscore
        $adminFilter = '';
        if (!$adminVisible) {
            $adminUserIds = User::whereHas('roles', function ($query) {
                $query->where('name', 'admin');
            })->pluck('id');

            if ($adminUserIds->isNotEmpty()) {
                Highscore::whereIn('player_id', $adminUserIds)->update([$rankColumn => 0]);
                $adminFilter = "AND NOT EXISTS (
                    SELECT 1 FROM model_has_roles mhr 
                    JOIN roles r ON mhr.role_id = r.id 
                    WHERE mhr.model_id = u.id 
                    AND mhr.model_type = 'OGame\\\\Models\\\\User' 
                    AND r.name = 'admin'
                )";
            }
        }

        // Execute atomic SQL window function ranking in a single query
        DB::statement("
            UPDATE highscores h
            JOIN (
                SELECT 
                    h2.id,
                    ROW_NUMBER() OVER (ORDER BY h2.{$scoreColumn} DESC, u.created_at ASC) as calculated_rank
                FROM highscores h2
                JOIN users u ON h2.player_id = u.id
                WHERE u.username != 'Legor'
                {$adminFilter}
            ) ranked ON h.id = ranked.id
            SET h.{$rankColumn} = ranked.calculated_rank,
                h.updated_at = NOW()
        ");

        $this->info("All player highscores for $scoreColumn completed!\n");
    }

    private function updateAllianceRank(HighscoreTypeEnum $type): void
    {
        $scoreColumn = $type->name;
        $rankColumn = ($type === HighscoreTypeEnum::military) ? 'military_built_rank' : $type->name . '_rank';
        $this->info("\nUpdating alliance highscore ranks for $type->name ($rankColumn)...");

        DB::statement("
            UPDATE alliance_highscores ah
            JOIN (
                SELECT 
                    ah2.id,
                    ROW_NUMBER() OVER (ORDER BY ah2.{$scoreColumn} DESC, a.created_at ASC) as calculated_rank
                FROM alliance_highscores ah2
                JOIN alliances a ON ah2.alliance_id = a.id
            ) ranked ON ah.id = ranked.id
            SET ah.{$rankColumn} = ranked.calculated_rank,
                ah.updated_at = NOW()
        ");

        $this->info("All alliance highscores for type $type->name completed!\n");
    }
}
