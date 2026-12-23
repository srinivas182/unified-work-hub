<?php

declare(strict_types=1);

use App\Modules\Leave\Http\Controllers\LeaveController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('leave/me', [LeaveController::class, 'mine'])->name('leave.me');
    Route::get('leave/team', [LeaveController::class, 'team'])->name('leave.team');
    Route::post('leave/count', [LeaveController::class, 'count'])->middleware('throttle:120,1')->name('leave.count');
    Route::get('leave/settings', [LeaveController::class, 'settings'])->name('leave.settings');
    Route::put('leave/settings/work-days', [LeaveController::class, 'workDays'])->name('leave.settings.work-days');
    Route::post('leave/types', [LeaveController::class, 'storeType'])->name('leave.types.store');
    Route::put('leave/types/{type}', [LeaveController::class, 'updateType'])->whereUuid('type')->name('leave.types.update');
    Route::post('leave/closed-days', [LeaveController::class, 'addClosedDay'])->name('leave.closed-days.store');
    Route::delete('leave/closed-days/{day}', [LeaveController::class, 'removeClosedDay'])->whereUuid('day')->name('leave.closed-days.destroy');
    Route::post('leave/people/{record}/adjustments', [LeaveController::class, 'adjust'])->whereUuid('record')->name('leave.adjustments.store');
    Route::put('leave/people/{record}/work-days', [LeaveController::class, 'personWorkDays'])->whereUuid('record')->name('leave.people.work-days');
});
