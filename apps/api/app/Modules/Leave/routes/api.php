<?php

declare(strict_types=1);

use App\Modules\Leave\Http\Controllers\LeaveController;
use App\Modules\Leave\Http\Controllers\LeaveRequestController;
use Illuminate\Support\Facades\Route;

// A note on leave (e.g. a sick note), by a link signed for 5 minutes.
Route::middleware('tenant')->get('leave/requests/{leave}/note', [LeaveRequestController::class, 'note'])
    ->whereUuid('leave')->middleware(['signed', 'throttle:60,1'])->name('leave.note');

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('leave/requests', [LeaveRequestController::class, 'index'])->name('leave.requests.index');
    Route::post('leave/requests', [LeaveRequestController::class, 'store'])->middleware('throttle:jobs')->name('leave.requests.store');
    Route::post('leave/requests/{leave}/last-day', [LeaveRequestController::class, 'changeLastDay'])->whereUuid('leave')->name('leave.requests.last-day');
    Route::post('leave/requests/{leave}/cancel', [LeaveRequestController::class, 'cancel'])->whereUuid('leave')->name('leave.requests.cancel');
    Route::post('leave/requests/{leave}/note', [LeaveRequestController::class, 'addNote'])->whereUuid('leave')->middleware('throttle:uploads')->name('leave.requests.note.store');
    Route::get('leave/requests/{leave}/note-link', [LeaveRequestController::class, 'noteLink'])->whereUuid('leave')->name('leave.requests.note-link');
    Route::get('leave/month', [LeaveRequestController::class, 'month'])->name('leave.month');
    Route::get('leave/away', [LeaveRequestController::class, 'away'])->name('leave.away');
    Route::put('leave/settings/max-away', [LeaveController::class, 'maxAway'])->name('leave.settings.max-away');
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
