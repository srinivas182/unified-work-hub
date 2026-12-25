<?php

declare(strict_types=1);

use App\Modules\Stock\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('stock/items', [StockController::class, 'index'])->name('stock.items.index');
    Route::get('stock/lookup', [StockController::class, 'lookup'])->middleware('throttle:240,1')->name('stock.lookup');
    Route::post('stock/items', [StockController::class, 'store'])->middleware('throttle:120,1')->name('stock.items.store');
    Route::get('stock/items/{item}', [StockController::class, 'show'])->whereUuid('item')->name('stock.items.show');
    Route::patch('stock/items/{item}', [StockController::class, 'update'])->whereUuid('item')->name('stock.items.update');
    Route::put('stock/items/{item}/levels/{location}', [StockController::class, 'level'])->whereUuid(['item', 'location'])->name('stock.items.level');
    Route::post('stock/items/{item}/adjust', [StockController::class, 'adjust'])->whereUuid('item')->name('stock.items.adjust');

    Route::get('stock/locations', [StockController::class, 'locations'])->name('stock.locations.index');
    Route::post('stock/locations', [StockController::class, 'addLocation'])->name('stock.locations.store');
    Route::patch('stock/locations/{location}', [StockController::class, 'updateLocation'])->whereUuid('location')->name('stock.locations.update');

    Route::post('stock/receive', [StockController::class, 'receive'])->name('stock.receive');
    Route::post('stock/move', [StockController::class, 'move'])->name('stock.move');
    Route::post('stock/counts', [StockController::class, 'count'])->name('stock.counts');

    Route::get('stock/jobs/{job}/parts', [StockController::class, 'jobParts'])->whereUuid('job')->name('stock.jobs.parts');
    Route::post('stock/jobs/{job}/parts', [StockController::class, 'useParts'])->whereUuid('job')->middleware('throttle:120,1')->name('stock.jobs.parts.use');
    Route::post('stock/jobs/{job}/parts/return', [StockController::class, 'returnParts'])->whereUuid('job')->middleware('throttle:60,1')->name('stock.jobs.parts.return');

    Route::get('stock/reorders', [StockController::class, 'reorders'])->name('stock.reorders.index');
    Route::post('stock/reorders/request', [StockController::class, 'requestReorders'])->middleware('throttle:30,1')->name('stock.reorders.request');
    Route::post('stock/reorders/{reorder}/dismiss', [StockController::class, 'dismissReorder'])->whereUuid('reorder')->name('stock.reorders.dismiss');
});
