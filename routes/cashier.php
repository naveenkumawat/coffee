<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Cashier\DashboardController;
use App\Http\Controllers\Cashier\TenderController;
use App\Http\Controllers\Cashier\TicketController;
use App\Http\Controllers\Cashier\TillController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $user = auth('admin')->user();

    if ($user?->canAccessInternalPanel('cashier')) {
        return redirect()->route('cashier.dashboard');
    }

    return redirect()->route('cashier.login');
})->name('root');

Route::middleware('guest:admin')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])
        ->defaults('panel', 'cashier')
        ->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->defaults('panel', 'cashier')
        ->name('login.store');
});

Route::middleware(['auth:admin', 'role:cashier,owner,manager,operator'])->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/till/open', [TillController::class, 'open'])->name('till.open');
    Route::post('/till/close', [TillController::class, 'close'])->name('till.close');
    Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('/tickets/{order}', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('/tickets/{order}/void', [TicketController::class, 'void'])->name('tickets.void');
    Route::post('/tickets/{order}/tenders', [TenderController::class, 'store'])->name('tickets.tenders.store');
    Route::post('/tickets/{order}/refunds', [TenderController::class, 'refund'])->name('tickets.refunds.store');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->defaults('panel', 'cashier')
        ->name('logout');
});
