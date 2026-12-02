<?php

namespace Modules\DailyTasks\Providers;

use Modules\DailyTasks\Services\DailyTaskService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DailyTasksServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'DailyTasks';

    protected string $nameLower = 'dailytasks';

    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(module_path('DailyTasks', '/resources/views'), 'dailytasks');
    }

    public function register(): void
    {
        parent::register();
        $this->mergeConfigFrom(module_path('DailyTasks', '/config/config.php'), 'dailytasks');
        $this->app->singleton(DailyTaskService::class);
    }
}
