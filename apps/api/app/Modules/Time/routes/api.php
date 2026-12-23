<?php

declare(strict_types=1);

use App\Modules\Time\Http\Controllers\CostController;
use App\Modules\Time\Http\Controllers\TimeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('time/week', [TimeController::class, 'week'])->name('time.week');
    Route::put('time/week/cell', [TimeController::class, 'cell'])->middleware('throttle:240,1')->name('time.cell');
    Route::put('time/week/billable', [TimeController::class, 'billable'])->name('time.billable');
    Route::post('time/week/submit', [TimeController::class, 'submit'])->middleware('throttle:30,1')->name('time.submit');
    Route::post('time/entries', [TimeController::class, 'store'])->middleware('throttle:120,1')->name('time.entries.store');
    Route::patch('time/entries/{entry}', [TimeController::class, 'update'])->whereUuid('entry')->name('time.entries.update');
    Route::delete('time/entries/{entry}', [TimeController::class, 'destroy'])->whereUuid('entry')->name('time.entries.destroy');
    Route::get('time/timer', [TimeController::class, 'running'])->name('time.timer');
    Route::post('time/timer/start', [TimeController::class, 'start'])->middleware('throttle:60,1')->name('time.timer.start');
    Route::post('time/timer/stop', [TimeController::class, 'stop'])->middleware('throttle:60,1')->name('time.timer.stop');
    Route::get('time/team', [TimeController::class, 'team'])->name('time.team');
    Route::post('time/team/remind', [TimeController::class, 'remind'])->middleware('throttle:10,1')->name('time.team.remind');
    Route::get('time/jobs/{job}', [TimeController::class, 'job'])->whereUuid('job')->name('time.job');

    // Sprint 24C: cost against budget, rates and billing hours.
    Route::get('time/jobs/{job}/cost', [CostController::class, 'show'])->whereUuid('job')->name('time.cost');
    Route::put('time/jobs/{job}/budget', [CostController::class, 'budget'])->whereUuid('job')->name('time.budget');
    Route::put('time/jobs/{job}/billing', [CostController::class, 'billing'])->whereUuid('job')->name('time.billing');
    Route::post('time/jobs/{job}/bill', [CostController::class, 'bill'])->whereUuid('job')->middleware('throttle:20,1')->name('time.bill');
    Route::post('time/jobs/{job}/invoice', [CostController::class, 'invoice'])->whereUuid('job')->middleware('throttle:20,1')->name('time.invoice');
    Route::post('time/cost-states', [CostController::class, 'states'])->name('time.cost-states');
    Route::get('time/rates', [CostController::class, 'rates'])->name('time.rates');
    Route::put('time/rates', [CostController::class, 'saveRate'])->name('time.rates.save');
});
