<?php

use Illuminate\Support\Facades\Route;
use Modules\Bots\Http\Controllers\Admin\BotAdminController;
use Modules\Bots\Http\Controllers\Admin\BotLogController;

Route::prefix('admin/bots')->name('admin.bots.')->group(function () {
    Route::get('/', [BotAdminController::class, 'index'])->name('index');
    Route::get('/logs', [BotLogController::class, 'index'])->name('logs');
    Route::get('/api/logs', [BotAdminController::class, 'fetchLogs'])->name('fetch-logs');
    Route::post('/run', [BotAdminController::class, 'runManual'])->name('run');
    Route::post('/autopilot/toggle', [BotAdminController::class, 'toggleAutopilot'])->name('autopilot.toggle');
    Route::post('/clear-logs', [BotAdminController::class, 'clearLogs'])->name('clear-logs');
    Route::post('/create', [BotAdminController::class, 'store'])->name('store');
    Route::get('/{id}/edit', [BotAdminController::class, 'edit'])->name('edit');
    Route::put('/{id}', [BotAdminController::class, 'update'])->name('update');
    Route::delete('/{id}', [BotAdminController::class, 'destroy'])->name('destroy');
});
