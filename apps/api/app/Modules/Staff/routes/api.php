<?php

declare(strict_types=1);

use App\Modules\Staff\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('staff/me', [StaffController::class, 'mine'])->name('staff.me');
    Route::post('staff', [StaffController::class, 'store'])->middleware('throttle:jobs')->name('staff.store');
    Route::get('staff/{record}', [StaffController::class, 'show'])->whereUuid('record')->name('staff.show');
    Route::put('staff/{record}', [StaffController::class, 'update'])->whereUuid('record')->name('staff.update');
    Route::post('staff/{record}/invite', [StaffController::class, 'invite'])->whereUuid('record')->middleware('throttle:jobs')->name('staff.invite');
    Route::post('staff/{record}/leaving', [StaffController::class, 'leaving'])->whereUuid('record')->name('staff.leaving');
});
