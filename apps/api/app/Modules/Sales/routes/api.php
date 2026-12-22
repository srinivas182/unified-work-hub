<?php

declare(strict_types=1);

use App\Modules\Sales\Http\Controllers\SalesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('sales/board', [SalesController::class, 'board'])->name('sales.board');
    Route::get('sales/dashboard', [SalesController::class, 'dashboard'])->name('sales.dashboard');
    Route::get('sales/deals', [SalesController::class, 'deals'])->name('sales.deals.index');
    Route::get('sales/mine', [SalesController::class, 'mine'])->name('sales.mine');
    Route::post('sales/notes/tidy', [SalesController::class, 'tidy'])->middleware('throttle:ai')->name('sales.notes.tidy');
    Route::put('sales/stages', [SalesController::class, 'stages'])->name('sales.stages');
    Route::post('sales/deals', [SalesController::class, 'store'])->middleware('throttle:60,1')->name('sales.deals.store');
    Route::patch('sales/deals/{deal}', [SalesController::class, 'update'])->whereUuid('deal')->name('sales.deals.update');
    Route::post('sales/deals/{deal}/won', [SalesController::class, 'won'])->whereUuid('deal')->name('sales.deals.won');
    Route::post('sales/deals/{deal}/lost', [SalesController::class, 'lost'])->whereUuid('deal')->name('sales.deals.lost');
    Route::delete('sales/deals/{deal}', [SalesController::class, 'destroy'])->whereUuid('deal')->name('sales.deals.destroy');
});
