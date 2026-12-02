<?php

namespace Modules\Bots\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function map(): void
    {
        Route::middleware(['web', 'auth', 'globalgame', 'locale', 'admin'])
            ->group(module_path('Bots', '/routes/web.php'));
    }
}
