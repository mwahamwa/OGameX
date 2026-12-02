<?php

use Illuminate\Support\Facades\Route;
use Modules\DarkMatterMarket\Http\Controllers\DarkMatterMarketController;

Route::get('/darkmatter', [DarkMatterMarketController::class, 'index'])->name('darkmatter.index');
Route::post('/premium/buy-dm-pack', [DarkMatterMarketController::class, 'buyDarkMatterPack'])->name('premium.buyDarkMatterPack');
Route::post('/premium/convert-dm', [DarkMatterMarketController::class, 'convertDarkMatter'])->name('premium.convertDarkMatter');
