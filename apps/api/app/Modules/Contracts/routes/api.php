<?php

declare(strict_types=1);

use App\Modules\Contracts\Http\Controllers\ContractController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    Route::get('contracts/file', [ContractController::class, 'file'])->middleware(['signed', 'throttle:120,1'])->name('contracts.file');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('contracts', [ContractController::class, 'index'])->name('contracts.index');
    Route::post('contracts', [ContractController::class, 'store'])->middleware('throttle:120,1')->name('contracts.store');
    Route::get('contracts/{contract}', [ContractController::class, 'show'])->whereUuid('contract')->name('contracts.show');
    Route::patch('contracts/{contract}', [ContractController::class, 'update'])->whereUuid('contract')->name('contracts.update');
    Route::post('contracts/{contract}/renew', [ContractController::class, 'renew'])->whereUuid('contract')->name('contracts.renew');
    Route::post('contracts/{contract}/end', [ContractController::class, 'end'])->whereUuid('contract')->name('contracts.end');
    Route::post('contracts/{contract}/file', [ContractController::class, 'attach'])->whereUuid('contract')->middleware('throttle:30,1')->name('contracts.attach');
});
