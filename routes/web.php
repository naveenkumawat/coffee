<?php

use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::name('customer.')->group(base_path('routes/customer.php'));

Route::prefix('administrator')->name('administrator.')->group(base_path('routes/administrator.php'));
Route::prefix('operator')->name('operator.')->group(base_path('routes/operator.php'));
Route::prefix('barista')->name('barista.')->group(base_path('routes/barista.php'));
Route::prefix('chef')->name('chef.')->group(base_path('routes/chef.php'));
Route::prefix('waiter')->name('waiter.')->group(base_path('routes/waiter.php'));
Route::prefix('platform')->name('platform.')->group(base_path('routes/platform.php'));
Route::prefix('cashier')->name('cashier.')->group(base_path('routes/cashier.php'));
Route::middleware('web')->group(base_path('routes/floor.php'));
Route::prefix('edge')->name('edge.')->group(base_path('routes/edge.php'));
Route::prefix('workforce')->name('workforce.')->middleware('auth:admin')->group(base_path('routes/workforce.php'));
