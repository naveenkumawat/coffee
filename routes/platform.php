<?php

use App\Http\Controllers\Platform\AuthenticatedSessionController;
use App\Http\Controllers\Platform\DashboardController;
use App\Http\Controllers\Platform\KnowledgeBaseController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\SupportTicketController;
use App\Http\Controllers\Platform\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:platform')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth:platform', 'platform'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
    Route::get('/tenants/create', [TenantController::class, 'create'])->name('tenants.create');
    Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
    Route::get('/tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
    Route::post('/tenants/{tenant}/suspend', [TenantController::class, 'suspend'])->name('tenants.suspend');
    Route::get('/support', [SupportTicketController::class, 'index'])->name('support.index');
    Route::get('/support/{ticket}', [SupportTicketController::class, 'show'])->name('support.show');
    Route::post('/support/{ticket}/reply', [SupportTicketController::class, 'reply'])->name('support.reply');
    Route::post('/support/{ticket}/escalate', [SupportTicketController::class, 'escalate'])->name('support.escalate');
    Route::post('/support/{ticket}/assign', [SupportTicketController::class, 'assign'])->name('support.assign');
    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('/plans/assign', [PlanController::class, 'assign'])->name('plans.assign');
    Route::get('/kb', [KnowledgeBaseController::class, 'index'])->name('kb.index');
    Route::post('/kb', [KnowledgeBaseController::class, 'store'])->name('kb.store');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
