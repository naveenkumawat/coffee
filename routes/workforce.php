<?php

use App\Http\Controllers\Workforce\SelfServiceController;
use Illuminate\Support\Facades\Route;

Route::get('me', [SelfServiceController::class, 'show'])->name('me');
