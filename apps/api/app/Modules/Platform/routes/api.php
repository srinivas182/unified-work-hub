<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\HealthController;
use App\Modules\Platform\Http\Controllers\RealtimeController;
use App\Modules\Platform\Http\Controllers\TestMailController;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class)->name('health');
Route::get('health/background', [HealthController::class, 'background'])->name('health.background');
Route::get('realtime', RealtimeController::class)->middleware(['tenant', 'auth:sanctum', 'member'])->name('realtime');
Route::get('test-emails', [TestMailController::class, 'index'])->middleware(['tenant', 'auth:sanctum', 'member'])->name('test-emails');
