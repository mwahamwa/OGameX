<?php

use Illuminate\Support\Facades\Route;
use Modules\GalacticEvents\Http\Controllers\Admin\GalacticEventsAdminController;

Route::get('/admin/galactic-events', [GalacticEventsAdminController::class, 'index'])->name('admin.galactic-events.index');
Route::post('/admin/galactic-events/toggle', [GalacticEventsAdminController::class, 'toggle'])->name('admin.galactic-events.toggle');
