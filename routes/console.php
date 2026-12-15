<?php

use OGame\Console\Commands\Scheduler\ArchiveFleetMissions;
use OGame\Console\Commands\Scheduler\CleanupBattleReports;
use OGame\Console\Commands\Scheduler\CleanupBotAiData;
use OGame\Console\Commands\Scheduler\CleanupDestroyedPlanets;
use OGame\Console\Commands\Scheduler\CleanupWreckFields;
use OGame\Console\Commands\Scheduler\DarkMatterRegenerateCommand;
use OGame\Console\Commands\Scheduler\DeleteInactivePlayers;
use OGame\Console\Commands\Scheduler\DeleteOldMessages;
use OGame\Console\Commands\Scheduler\GenerateAllianceHighscores;
use OGame\Console\Commands\Scheduler\GenerateHighscoreRanks;
use OGame\Console\Commands\Scheduler\GenerateHighscores;
use OGame\Console\Commands\Scheduler\ProcessFleetArrivals;
use OGame\Console\Commands\Scheduler\ResetDebrisFields;
use OGame\Services\SettingsService;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

$isCronEnabled = function (string $commandKey): bool {
    try {
        return app(SettingsService::class)->get("cron_enabled_{$commandKey}", '1') === '1';
    } catch (Throwable $e) {
        return true;
    }
};

Schedule::command(GenerateHighscores::class)->everyFiveMinutes()->withoutOverlapping(10)->when(fn () => $isCronEnabled('ogamex:scheduler:generate-highscores'));
// Alliance highscores should run after player highscores since they depend on them
Schedule::command(GenerateAllianceHighscores::class)->everyFiveMinutes()->withoutOverlapping(10)->when(fn () => $isCronEnabled('ogamex:scheduler:generate-alliance-highscores'));
// Generates ranks for both player and alliance highscores
Schedule::command(GenerateHighscoreRanks::class)->everyFiveMinutes()->withoutOverlapping(10)->when(fn () => $isCronEnabled('ogamex:scheduler:generate-highscore-ranks'));

// Reset empty debris fields weekly on Monday at 1:00 AM
Schedule::command(ResetDebrisFields::class)->weeklyOn(1, '1:00')->when(fn () => $isCronEnabled('ogamex:scheduler:reset-debris-fields'));

// Clean up wreck fields hourly
Schedule::command(CleanupWreckFields::class)->hourly()->withoutOverlapping(60)->when(fn () => $isCronEnabled('ogamex:scheduler:cleanup-wreckfields'));

// Delete messages once they have aged out of the seven-day retention window
Schedule::command(DeleteOldMessages::class)->hourly()->withoutOverlapping(60)->when(fn () => $isCronEnabled('ogamex:scheduler:delete-old-messages'));

// Purge bot-vs-bot battle reports older than retention window hourly
Schedule::command(CleanupBattleReports::class, ['--bot-hours' => max(1, (int) config('bots.battle_retention_hours', 24))])->hourly()->withoutOverlapping(120)->when(fn () => $isCronEnabled('ogamex:scheduler:cleanup-battle-reports'));

// Purge stale bot AI trajectory backups and expired rotated archives daily
Schedule::command(CleanupBotAiData::class)->dailyAt('04:00')->withoutOverlapping(30)->when(fn () => $isCronEnabled('ogamex:scheduler:cleanup-bot-ai-data'));

// Permanently delete destroyed planets/moons flagged for at least 24 hours (official 3:00 cycle)
Schedule::command(CleanupDestroyedPlanets::class)->dailyAt('03:00')->withoutOverlapping(60)->when(fn () => $isCronEnabled('ogamex:scheduler:cleanup-destroyed-planets'));

// Purge old processed fleet missions and queues hourly (24h retention keeps tables compact without large flush spikes)
Schedule::command(ArchiveFleetMissions::class, ['--days' => 1])->hourly()->withoutOverlapping(60)->when(fn () => $isCronEnabled('ogamex:scheduler:archive-fleet-missions'));

// Process Dark Matter regeneration every 5 minutes
Schedule::command(DarkMatterRegenerateCommand::class)->everyFiveMinutes()->withoutOverlapping(5)->when(fn () => $isCronEnabled('ogamex:scheduler:darkmatter-regenerate'));

// Process overdue fleet arrival jobs as fallback after worker downtime
Schedule::command(ProcessFleetArrivals::class)->everyMinute()->withoutOverlapping(10)->when(fn () => $isCronEnabled('ogamex:scheduler:process-fleet-arrivals'));

// Delete players that have been inactive beyond the configured threshold (0 = disabled)
Schedule::command(DeleteInactivePlayers::class)->daily()->withoutOverlapping()->when(fn () => $isCronEnabled('ogamex:scheduler:delete-inactive-players'));
