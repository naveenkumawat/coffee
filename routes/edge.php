<?php

use App\Http\Controllers\Edge\EdgeApiController;
use Illuminate\Support\Facades\Route;

Route::get('catalog', [EdgeApiController::class, 'catalog'])->name('catalog');
Route::post('sales', [EdgeApiController::class, 'sale'])->name('sales');
Route::get('tokens', [EdgeApiController::class, 'tokens'])->name('tokens');
Route::get('kds', [EdgeApiController::class, 'kds'])->name('kds');
Route::get('dashboard', [EdgeApiController::class, 'dashboard'])->name('dashboard');
Route::post('sync', [EdgeApiController::class, 'sync'])->name('sync');
