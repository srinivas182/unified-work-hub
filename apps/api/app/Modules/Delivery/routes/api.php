<?php

declare(strict_types=1);

use App\Modules\Delivery\Http\Controllers\DeliveryController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    Route::get('delivery/photo', [DeliveryController::class, 'photo'])->middleware(['signed', 'throttle:120,1'])->name('delivery.photo');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('jobs/{job}/stops', [DeliveryController::class, 'forJob'])->whereUuid('job')->name('delivery.stops.index');
    Route::post('jobs/{job}/stops', [DeliveryController::class, 'add'])->whereUuid('job')->name('delivery.stops.store');
    Route::patch('stops/{stop}', [DeliveryController::class, 'update'])->whereUuid('stop')->name('delivery.stops.update');
    Route::delete('stops/{stop}', [DeliveryController::class, 'remove'])->whereUuid('stop')->name('delivery.stops.destroy');
    Route::get('delivery/board', [DeliveryController::class, 'board'])->name('delivery.board');
    Route::post('stops/{stop}/move', [DeliveryController::class, 'move'])->whereUuid('stop')->name('delivery.stops.move');
    Route::post('delivery/runs/order', [DeliveryController::class, 'order'])->name('delivery.runs.order');
    Route::get('delivery/my-run', [DeliveryController::class, 'myRun'])->name('delivery.my-run');
    Route::post('stops/{stop}/arrive', [DeliveryController::class, 'arrive'])->whereUuid('stop')->name('delivery.stops.arrive');
    Route::post('stops/{stop}/done', [DeliveryController::class, 'complete'])->whereUuid('stop')->middleware('throttle:uploads')->name('delivery.stops.done');
    Route::post('stops/{stop}/failed', [DeliveryController::class, 'fail'])->whereUuid('stop')->middleware('throttle:uploads')->name('delivery.stops.failed');
});
