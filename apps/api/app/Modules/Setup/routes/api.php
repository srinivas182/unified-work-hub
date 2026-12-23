<?php

declare(strict_types=1);

use App\Modules\Setup\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('setup/packs', [SetupController::class, 'packs'])->name('setup.packs');
    Route::get('setup/first-steps', [SetupController::class, 'firstSteps'])->name('setup.first-steps');
    Route::post('setup/suggest', [SetupController::class, 'suggest'])->middleware('throttle:ai')->name('setup.suggest');
    Route::post('setup/apply', [SetupController::class, 'apply'])->middleware('throttle:jobs')->name('setup.apply');
});
