<?php

use Illuminate\Support\Facades\Route;
use Modules\DailyTasks\Http\Controllers\DailyTasksController;

Route::get('/daily-tasks', [DailyTasksController::class, 'index'])->name('dailytasks.index');
Route::post('/daily-tasks/claim', [DailyTasksController::class, 'claim'])->name('dailytasks.claim');
