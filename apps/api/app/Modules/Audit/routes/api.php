<?php

declare(strict_types=1);

use App\Modules\Audit\Http\Controllers\AuditEventController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('audit-events', [AuditEventController::class, 'index'])->middleware('throttle:60,1')->name('audit-events.index');
    Route::get('audit-events/export', [AuditEventController::class, 'export'])->middleware('throttle:10,1')->name('audit-events.export');
    Route::get('audit-settings', [AuditEventController::class, 'settings'])->name('audit-settings.show');
    Route::put('audit-settings', [AuditEventController::class, 'updateSettings'])->name('audit-settings.update');
});
