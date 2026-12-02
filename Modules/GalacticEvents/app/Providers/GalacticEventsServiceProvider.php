<?php

namespace Modules\GalacticEvents\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\GalacticEvents\Console\Commands\SpawnGalaxyAnomalies;
use Modules\GalacticEvents\Services\GalacticEventService;
use Modules\GalacticEvents\Services\GalaxyAnomalyService;
use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;
use OGame\Services\SettingsService;
use Throwable;

class GalacticEventsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'GalacticEvents';

    protected string $nameLower = 'galacticevents';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->loadViewsFrom(module_path('GalacticEvents', '/resources/views'), 'galacticevents');

        if ($this->app->runningInConsole()) {
            $this->commands([SpawnGalaxyAnomalies::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $isEnabled = static function (string $commandKey): bool {
                try {
                    return app(SettingsService::class)->get("cron_enabled_{$commandKey}", '1') === '1';
                } catch (Throwable) {
                    return true;
                }
            };

            $schedule->command(SpawnGalaxyAnomalies::class)
                ->everyThirtyMinutes()
                ->withoutOverlapping(30)
                ->when(static fn (): bool => $isEnabled('ogamex:scheduler:spawn-galaxy-anomalies'));
        });

        ModuleSlotService::register('admin.nav', static fn (): string => view('galacticevents::partials.admin-nav-item')->render());
    }

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path('GalacticEvents', '/config/config.php'), 'galacticevents');
        $this->app->singleton(GalacticEventService::class);
        $this->app->singleton(GalaxyAnomalyService::class);
    }
}
