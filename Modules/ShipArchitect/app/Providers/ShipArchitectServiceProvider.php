<?php

namespace Modules\ShipArchitect\Providers;

use Nwidart\Modules\Support\ModuleServiceProvider;
use OGame\Services\ModuleSlotService;

class ShipArchitectServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'ShipArchitect';

    protected string $nameLower = 'shiparchitect';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->loadViewsFrom(module_path('ShipArchitect', '/resources/views'), 'shiparchitect');
        $this->loadTranslationsFrom(module_path('ShipArchitect', '/lang'), 'shiparchitect');

        // Register in-game menu slot
        ModuleSlotService::register('menu.after_shipyard', static function (array $data): string {
            return view('shiparchitect::partials.menu-item')->render();
        });
    }

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path('ShipArchitect', '/config/config.php'), 'shiparchitect');
    }
}
