<?php

namespace Modules\Tournaments\Providers;

use Modules\Tournaments\Services\TournamentService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TournamentsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Tournaments';

    protected string $nameLower = 'tournaments';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(module_path('Tournaments', '/resources/views'), 'tournaments');
    }

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path('Tournaments', '/config/config.php'), 'tournaments');
        $this->app->singleton(TournamentService::class);
    }
}
