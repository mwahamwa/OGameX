<?php

namespace Modules\DarkMatterMarket\Providers;

use Modules\DarkMatterMarket\Services\DarkMatterMarketService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DarkMatterMarketServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'DarkMatterMarket';

    protected string $nameLower = 'darkmattermarket';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(module_path('DarkMatterMarket', '/resources/views'), 'darkmattermarket');
    }

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path('DarkMatterMarket', '/config/config.php'), 'darkmattermarket');
        $this->app->singleton(DarkMatterMarketService::class);
    }
}
