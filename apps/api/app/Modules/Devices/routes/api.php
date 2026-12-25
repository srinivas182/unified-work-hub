<?php

declare(strict_types=1);

use App\Modules\Devices\Http\Controllers\DevicesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('clients/{client}/it', [DevicesController::class, 'client'])->whereUuid('client')->name('devices.client');
    Route::post('clients/{client}/devices', [DevicesController::class, 'addDevice'])->whereUuid('client')->name('devices.store');
    Route::patch('devices/{device}', [DevicesController::class, 'saveDevice'])->whereUuid('device')->name('devices.update');
    Route::delete('devices/{device}', [DevicesController::class, 'removeDevice'])->whereUuid('device')->name('devices.destroy');
    Route::get('jobs/{job}/devices', [DevicesController::class, 'forJob'])->whereUuid('job')->name('devices.job');
    Route::post('jobs/{job}/devices', [DevicesController::class, 'link'])->whereUuid('job')->name('devices.job.link');
    Route::post('clients/{client}/contracts', [DevicesController::class, 'addContract'])->whereUuid('client')->name('devices.contracts.store');
    Route::patch('support-contracts/{contract}', [DevicesController::class, 'saveContract'])->whereUuid('contract')->name('devices.contracts.update');
});
