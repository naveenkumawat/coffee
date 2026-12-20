<?php

use App\Http\Controllers\Workforce\SelfServiceController;
use Illuminate\Support\Facades\Route;

Route::get('me', [SelfServiceController::class, 'show'])->name('me');
Route::post('clock', [SelfServiceController::class, 'clock'])->name('clock');
Route::post('leave', [SelfServiceController::class, 'leave'])->name('leave');
