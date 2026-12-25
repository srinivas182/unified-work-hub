<?php

declare(strict_types=1);

use App\Modules\Assets\Http\Controllers\AssetController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('assets', [AssetController::class, 'index'])->name('assets.index');
    Route::post('assets', [AssetController::class, 'store'])->middleware('throttle:120,1')->name('assets.store');
    Route::get('assets/maintenance', [AssetController::class, 'maintenance'])->name('assets.maintenance');
    Route::get('assets/{asset}', [AssetController::class, 'show'])->whereUuid('asset')->name('assets.show');
    Route::patch('assets/{asset}', [AssetController::class, 'update'])->whereUuid('asset')->name('assets.update');
    Route::post('assets/{asset}/plans', [AssetController::class, 'addPlan'])->whereUuid('asset')->name('assets.plans.store');
    Route::post('assets/{asset}/readings', [AssetController::class, 'reading'])->whereUuid('asset')->middleware('throttle:120,1')->name('assets.readings');
    Route::post('assets/{asset}/log', [AssetController::class, 'log'])->whereUuid('asset')->middleware('throttle:60,1')->name('assets.log');
    Route::get('assets/mine', [AssetController::class, 'mine'])->name('assets.mine');
    Route::get('assets/lookup', [AssetController::class, 'lookup'])->middleware('throttle:60,1')->name('assets.lookup');
    Route::get('assets/labels', [AssetController::class, 'labels'])->middleware('throttle:asset-files')->name('assets.labels');
    Route::get('assets/{asset}/logbook', [AssetController::class, 'logbook'])->whereUuid('asset')->middleware('throttle:asset-files')->name('assets.logbook');
    Route::get('assets/{asset}/trips', [AssetController::class, 'trips'])->whereUuid('asset')->name('assets.trips');
    Route::post('assets/{asset}/trips', [AssetController::class, 'logTrip'])->whereUuid('asset')->middleware('throttle:120,1')->name('assets.trips.store');
    Route::post('assets/move-delivery-vans', [AssetController::class, 'moveVans'])->middleware('throttle:10,1')->name('assets.vans.move');
    Route::patch('asset-plans/{plan}', [AssetController::class, 'updatePlan'])->whereUuid('plan')->name('assets.plans.update');
    Route::post('asset-plans/{plan}/done', [AssetController::class, 'done'])->whereUuid('plan')->name('assets.plans.done');
    Route::post('asset-plans/{plan}/job', [AssetController::class, 'makeJob'])->whereUuid('plan')->name('assets.plans.job');
});
