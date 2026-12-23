<?php

declare(strict_types=1);

use App\Modules\Delivery\Http\Controllers\DeliveryController;
use App\Modules\Delivery\Http\Controllers\FleetController;
use Illuminate\Support\Facades\Route;

// The receiver's tracking page (no account; the private link is the key).
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('track-links/{token}', [FleetController::class, 'track'])->name('delivery.public.track');
});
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
    Route::post('stops/{stop}/tracking', [FleetController::class, 'trackingLink'])->whereUuid('stop')->name('delivery.stops.tracking');
    Route::get('companies/{company}/fleet', [FleetController::class, 'index'])->whereUuid('company')->name('delivery.fleet.index');
    Route::post('companies/{company}/fleet/vehicles', [FleetController::class, 'addVehicle'])->whereUuid('company')->name('delivery.fleet.vehicles.store');
    Route::patch('companies/{company}/fleet/vehicles/{vehicle}', [FleetController::class, 'saveVehicle'])->whereUuid(['company', 'vehicle'])->name('delivery.fleet.vehicles.update');
    Route::delete('companies/{company}/fleet/vehicles/{vehicle}', [FleetController::class, 'removeVehicle'])->whereUuid(['company', 'vehicle'])->name('delivery.fleet.vehicles.destroy');
    Route::put('companies/{company}/fleet/drivers/{user}', [FleetController::class, 'savePapers'])->whereUuid(['company', 'user'])->name('delivery.fleet.drivers.update');
    Route::post('stops/{stop}/failed', [DeliveryController::class, 'fail'])->whereUuid('stop')->middleware('throttle:uploads')->name('delivery.stops.failed');
});
