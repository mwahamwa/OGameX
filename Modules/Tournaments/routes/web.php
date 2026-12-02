<?php

use Illuminate\Support\Facades\Route;
use Modules\Tournaments\Http\Controllers\TournamentController;

Route::get('/tournament', [TournamentController::class, 'index'])->name('tournament.index');
Route::post('/tournament/title/select', [TournamentController::class, 'selectTitle'])->name('tournament.title.select');
