<?php

namespace Modules\Bots\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Bots\Console\Commands\BenchmarkBotAi;
use Modules\Bots\Console\Commands\CreateBots;
use Modules\Bots\Console\Commands\ExportBotAiDataset;
use Modules\Bots\Console\Commands\RunAdminAutopilot;
use Modules\Bots\Console\Commands\RunBots;
use Modules\Bots\Console\Commands\TrainBotAiColab;
use Modules\Bots\Services\AdminAutopilotService;
use Modules\Bots\Services\BotAiFfiService;
use Modules\Bots\Services\BotAiTrajectoryLogger;
use Modules\Bots\Services\BotCombatService;
use Modules\Bots\Services\BotLifeformService;
use Modules\Bots\Services\BotOrionService;
use Modules\Bots\Services\BotTechTreePlanner;
use Modules\Bots\Services\BotThreatAdaptationService;
use Modules\Bots\Services\BotTurnService;
use Modules\Bots\Services\DynamicDecisionEngine;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;
use OGame\Services\SettingsService;
use Throwable;

class BotsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Bots';

    protected string $nameLower = 'bots';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->loadViewsFrom(module_path('Bots', '/resources/views'), 'bots');

        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateBots::class,
                RunBots::class,
                RunAdminAutopilot::class,
                ExportBotAiDataset::class,
                TrainBotAiColab::class,
                BenchmarkBotAi::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $isEnabled = static function (string $commandKey): bool {
                try {
                    return app(SettingsService::class)->get("cron_enabled_{$commandKey}", '1') === '1';
                } catch (Throwable) {
                    return true;
                }
            };

            $intervalSeconds = max(0, (int) config('bots.run_every_seconds', 0));
            if ($intervalSeconds > 0 && $intervalSeconds < 60) {
                return;
            }

            $intervalMinutes = max(1, (int) config('bots.run_every_minutes', 5));
            $event = $schedule->command(RunBots::class)
                ->when(static fn (): bool => $isEnabled('bot:run'));

            match ($intervalMinutes) {
                1 => $event->everyMinute(),
                2 => $event->everyTwoMinutes(),
                3 => $event->everyThreeMinutes(),
                4 => $event->everyFourMinutes(),
                5 => $event->everyFiveMinutes(),
                default => $event->cron("*/{$intervalMinutes} * * * *"),
            };

            $autopilotMinutes = max(1, (int) config('bots.admin_autopilot_every_minutes', 5));
            $apEvent = $schedule->command(RunAdminAutopilot::class)
                ->when(static fn (): bool => app(AdminAutopilotService::class)->isEnabled());
            match ($autopilotMinutes) {
                1 => $apEvent->everyMinute(),
                2 => $apEvent->everyTwoMinutes(),
                3 => $apEvent->everyThreeMinutes(),
                4 => $apEvent->everyFourMinutes(),
                5 => $apEvent->everyFiveMinutes(),
                default => $apEvent->cron("*/{$autopilotMinutes} * * * *"),
            };
        });

        ModuleSlotService::register('admin.nav', static fn (): string => view('bots::partials.admin-nav-item')->render());
    }

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path('Bots', '/config/config.php'), 'bots');
        $this->app->singleton(BotAiTrajectoryLogger::class);
        $this->app->bind(BotAiFfiService::class);
        $this->app->bind(static function ($app): DynamicDecisionEngine {
            class_exists(BotTurnService::class);

            return new DynamicDecisionEngine(
                $app->make(BotTechTreePlanner::class),
                $app->make(BotThreatAdaptationService::class),
                $app->make(BotAiFfiService::class)
            );
        });
        $this->app->bind(BotTurnService::class);
        $this->app->bind(AdminAutopilotService::class);
        $this->app->bind(BotLifeformService::class);
        $this->app->bind(BotOrionService::class);
        $this->app->bind(BotCombatService::class);
        $this->app->bind(BotThreatAdaptationService::class);
    }
}
