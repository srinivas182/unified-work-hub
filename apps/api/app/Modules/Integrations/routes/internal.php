<?php

declare(strict_types=1);

use App\Modules\Integrations\Http\Controllers\PlatformKeysController;
use Illuminate\Support\Facades\Route;

// From the control plane when HQ changes platform keys (ADR-0043).
Route::put('platform/settings', [PlatformKeysController::class, 'receive'])->name('platform.settings.receive');
