<?php

use Illuminate\Support\Facades\Route;
use Modules\ProjectOrion\Http\Controllers\ProjectOrionController;

Route::prefix('orion')->name('projectorion.')->group(function (): void {
    Route::get('/', [ProjectOrionController::class, 'index'])->name('index');
    Route::post('/converter', [ProjectOrionController::class, 'updateConverter'])->name('converter.update');
    Route::post('/converter/bulk', [ProjectOrionController::class, 'bulkUpdateConverter'])->name('converter.bulk');
    Route::post('/control-center/upgrade', [ProjectOrionController::class, 'upgradeControlBuilding'])->name('controlcenter.upgrade');
    Route::post('/control-center/cancel', [ProjectOrionController::class, 'cancelControlBuilding'])->name('controlcenter.cancel');

    Route::post('/anomalies/scan', [ProjectOrionController::class, 'scanAnomaly'])->name('anomalies.scan');
    Route::post('/anomalies/research', [ProjectOrionController::class, 'researchAnomaly'])->name('anomalies.research');
    Route::post('/anomalies/abandon', [ProjectOrionController::class, 'abandonAnomaly'])->name('anomalies.abandon');
    Route::post('/anomalies/launch', [ProjectOrionController::class, 'launchWave'])->name('anomalies.launch');
    Route::post('/anomalies/spy', [ProjectOrionController::class, 'spyAnomaly'])->name('anomalies.spy');
    Route::post('/anomalies/intercept', [ProjectOrionController::class, 'interceptPvp'])->name('anomalies.intercept');
    Route::post('/anomalies/claim', [ProjectOrionController::class, 'claimRewards'])->name('anomalies.claim');

    Route::post('/groups/create', [ProjectOrionController::class, 'createGroup'])->name('groups.create');
    Route::post('/groups/join', [ProjectOrionController::class, 'joinGroup'])->name('groups.join');
    Route::post('/groups/leave', [ProjectOrionController::class, 'leaveGroup'])->name('groups.leave');
    Route::post('/groups/commit-ships', [ProjectOrionController::class, 'commitGroupShips'])->name('groups.commit');
    Route::post('/groups/withdraw-ships', [ProjectOrionController::class, 'withdrawGroupShips'])->name('groups.withdraw');
});
