<?php

use App\Http\Controllers\Floor\FloorPlanController;
use App\Http\Controllers\Floor\KdsController;
use App\Http\Controllers\Floor\KioskController;
use App\Http\Controllers\Floor\MenuBoardController;
use App\Http\Controllers\Floor\PrintJobController;
use App\Http\Controllers\Floor\TokenBoardController;
use Illuminate\Support\Facades\Route;

Route::get('/display/tokens', [TokenBoardController::class, 'show'])->name('display.tokens');
Route::get('/display/menu', [MenuBoardController::class, 'show'])->name('display.menu');
Route::get('/display/tokens.json', [TokenBoardController::class, 'json'])->name('display.tokens.json');

Route::get('/kiosk', [KioskController::class, 'show'])->name('kiosk.show');

Route::middleware(['auth:admin'])->group(function (): void {
    Route::get('/kds/{station}', [KdsController::class, 'show'])->name('kds.show');
    Route::get('/kds/{station}/queue.json', [KdsController::class, 'queue'])->name('kds.queue');
    Route::post('/kds/tickets/{orderPreparation}/bump', [KdsController::class, 'bump'])->name('kds.bump');
    Route::post('/kds/tickets/{orderPreparation}/recall', [KdsController::class, 'recall'])->name('kds.recall');
    Route::post('/kds/tickets/{orderPreparation}/delay', [KdsController::class, 'delay'])->name('kds.delay');
    Route::get('/floor', FloorPlanController::class)->name('floor.plan');
    Route::post('/print-jobs/{printJob}/retry', [PrintJobController::class, 'retry'])->name('print-jobs.retry');
    Route::post('/print-jobs/{printJob}/reprint', [PrintJobController::class, 'reprint'])->name('print-jobs.reprint');
});

Route::middleware(['auth:admin', 'device:kiosk'])->group(function (): void {
    Route::get('/kiosk/catalog.json', [KioskController::class, 'catalog'])->name('kiosk.catalog');
    Route::post('/kiosk/checkout', [KioskController::class, 'checkout'])->name('kiosk.checkout');
});
