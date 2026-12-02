<?php

namespace Modules\Tournaments\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function map(): void
    {
        Route::middleware(['web', 'auth', 'banned', 'globalgame', 'locale', 'firstlogin'])
            ->group(module_path('Tournaments', '/routes/web.php'));
    }
}
