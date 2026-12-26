<?php

declare(strict_types=1);

use App\Modules\Setup\Http\Controllers\BaselineController;
use App\Modules\Setup\Http\Controllers\GoLiveController;
use App\Modules\Setup\Http\Controllers\PilotResultsController;
use App\Modules\Setup\Http\Controllers\SetupBundleController;
use App\Modules\Setup\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('setup/packs', [SetupController::class, 'packs'])->name('setup.packs');
    Route::get('setup/first-steps', [SetupController::class, 'firstSteps'])->name('setup.first-steps');
    Route::get('setup/getting-started', [SetupController::class, 'gettingStarted'])->name('setup.getting-started');
    Route::post('setup/getting-started/tips-off', [SetupController::class, 'tipsOff'])->name('setup.getting-started.tips-off');
    Route::post('setup/suggest', [SetupController::class, 'suggest'])->middleware('throttle:ai')->name('setup.suggest');
    Route::get('setup/go-live', [GoLiveController::class, 'show'])->name('setup.go-live.show');
    Route::post('setup/go-live', [GoLiveController::class, 'store'])->middleware('throttle:jobs')->name('setup.go-live.store');
    Route::get('setup/results', [PilotResultsController::class, 'index'])->name('setup.results.index');
    Route::get('setup/results/pdf', [PilotResultsController::class, 'pdf'])->middleware('throttle:jobs')->name('setup.results.pdf');
    Route::put('setup/results/{company}/after', [PilotResultsController::class, 'after'])->whereUuid('company')->middleware('throttle:jobs')->name('setup.results.after');
    Route::get('setup/baseline', [BaselineController::class, 'index'])->name('setup.baseline.index');
    Route::put('setup/baseline/{company}', [BaselineController::class, 'save'])->whereUuid('company')->middleware('throttle:jobs')->name('setup.baseline.save');
    Route::post('setup/baseline/{company}/measure', [BaselineController::class, 'measure'])->whereUuid('company')->middleware('throttle:jobs')->name('setup.baseline.measure');
    Route::get('setup/bundle', [SetupBundleController::class, 'export'])->middleware('throttle:jobs')->name('setup.bundle.export');
    Route::post('setup/bundle/preview', [SetupBundleController::class, 'preview'])->middleware('throttle:uploads')->name('setup.bundle.preview');
    Route::post('setup/bundle/apply', [SetupBundleController::class, 'apply'])->middleware('throttle:uploads')->name('setup.bundle.apply');
    Route::post('setup/apply', [SetupController::class, 'apply'])->middleware('throttle:jobs')->name('setup.apply');
});
