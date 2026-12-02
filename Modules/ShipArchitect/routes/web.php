<?php

use Illuminate\Support\Facades\Route;
use Modules\ShipArchitect\Http\Controllers\ShipArchitectController;
use Modules\ShipArchitect\Http\Controllers\ShipProductionController;

Route::prefix('ship-architect')->name('shiparchitect.')->group(function () {
    Route::get('/', [ShipArchitectController::class, 'index'])->name('index');
    Route::get('/designer', [ShipArchitectController::class, 'designer'])->name('designer');
    Route::post('/calculate-ajax', [ShipArchitectController::class, 'calculateAjax'])->name('calculate-ajax');
    Route::post('/save', [ShipArchitectController::class, 'saveBlueprint'])->name('save');
    Route::post('/delete/{id}', [ShipArchitectController::class, 'deleteBlueprint'])->name('delete');

    Route::get('/production', [ShipProductionController::class, 'index'])->name('production');
    Route::post('/order', [ShipProductionController::class, 'order'])->name('order');
});
