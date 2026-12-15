<?php

namespace OGame\Providers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use OGame\Exceptions\Handler;
use OGame\Facades\AppUtil;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\Listeners\OctaneResetStateListener;
use OGame\Models\FleetMission;
use OGame\Models\User;
use OGame\Observers\FleetMissionObserver;
use OGame\Observers\UserObserver;
use OGame\Queue\DeadlockRetryingDatabaseConnector;
use OGame\Services\SettingsService;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    final public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Legacy JS bundles are plain concatenated scripts that rely on jQuery globals
        // and must not be treated as ES modules.
        Vite::useScriptTagAttributes(['type' => false]);

        // Register composer file for the main ingame layout.
        view()->composer('ingame.layouts.main', 'OGame\Http\ViewComposers\IngameMainComposer');

        // Fleet arrival jobs are tracked by their database jobs-table ID. This only works
        // with the 'database' queue driver. Validate at boot so misconfiguration is caught
        // early rather than causing silent job-cancellation failures at runtime.
        $connection = config('queue.default');
        $driver = config("queue.connections.{$connection}.driver");
        if (!in_array($driver, ['database', 'sync', 'null'], true)) {
            throw new RuntimeException(
                "Queue driver \"{$driver}\" is not supported for fleet arrival job tracking. " .
                'OGameX requires the "database" queue driver (or "sync"/"null" for testing). ' .
                'Set QUEUE_CONNECTION=database in your .env file.'
            );
        }

        Queue::addConnector('database', function (): DeadlockRetryingDatabaseConnector {
            return new DeadlockRetryingDatabaseConnector($this->app->make('db'));
        });

        // Flush request/job-scoped singletons & static caches between queued jobs in long-lived workers.
        $resetQueueWorkerState = static function (): void {
            app(OctaneResetStateListener::class)->handle();
        };
        Queue::after($resetQueueWorkerState);
        Queue::failing($resetQueueWorkerState);

        // Register model observers
        FleetMission::observe(FleetMissionObserver::class);
        User::observe(UserObserver::class);

        // Register @moduleSlot Blade directive for module view injection
        Blade::directive('moduleSlot', function (string $expression): string {
            return "<?php echo \\OGame\\Services\\ModuleSlotService::render({$expression}); ?>";
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    final public function register(): void
    {
        $this->app->singleton(function ($app): SettingsService {
            return new SettingsService();
        });

        $this->app->singleton(function ($app): PlayerServiceFactory {
            return new PlayerServiceFactory();
        });

        $this->app->singleton(function ($app): PlanetServiceFactory {
            return new PlanetServiceFactory(
                $app->make(SettingsService::class),
                $app->make(PlayerServiceFactory::class)
            );
        });

        $this->app->singleton(ExceptionHandler::class, Handler::class);
        $this->app->singleton('appUtil', fn () => new AppUtil());
    }
}
