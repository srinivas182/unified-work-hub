<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class)->name('health');
Route::get('health/background', [HealthController::class, 'background'])->name('health.background');
