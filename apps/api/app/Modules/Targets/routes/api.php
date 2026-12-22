<?php

declare(strict_types=1);

use App\Modules\Targets\Http\Controllers\TimeTargetController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('time-targets/hours', [TimeTargetController::class, 'hours'])->name('targets.hours.show');
    Route::put('time-targets/hours', [TimeTargetController::class, 'saveHours'])->name('targets.hours.save');
    Route::get('time-targets/holidays', [TimeTargetController::class, 'holidays'])->name('targets.holidays');
    Route::get('time-targets/rules', [TimeTargetController::class, 'rules'])->name('targets.rules.index');
    Route::post('time-targets/rules', [TimeTargetController::class, 'storeRule'])->name('targets.rules.store');
    Route::put('time-targets/rules/{rule}', [TimeTargetController::class, 'updateRule'])->whereUuid('rule')->name('targets.rules.update');
    Route::delete('time-targets/rules/{rule}', [TimeTargetController::class, 'destroyRule'])->whereUuid('rule')->name('targets.rules.destroy');
    Route::get('jobs/{job}/time-targets', [TimeTargetController::class, 'job'])->whereUuid('job')->name('targets.job');
});
