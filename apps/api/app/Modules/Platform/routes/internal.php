<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\InternalFeatureController;
use App\Modules\Platform\Http\Controllers\InternalMoveController;
use Illuminate\Support\Facades\Route;

Route::put('groups/{group}/features', [InternalFeatureController::class, 'update'])->whereUuid('group')->name('groups.features');

// Deleting a cancelled workspace, 90 days on (Sprint 53I, ADR-0149).
Route::post('groups/{group}/erase', [InternalMoveController::class, 'erase'])->whereUuid('group')->name('groups.erase');

// Moving a workspace between cells (Sprint 47A-2, ADR-0134).
Route::prefix('moves/{move}')->whereUuid('move')->name('moves.')->group(function (): void {
    Route::post('export', [InternalMoveController::class, 'export'])->name('export');
    Route::post('archive', [InternalMoveController::class, 'archive'])->name('archive');
    Route::post('import', [InternalMoveController::class, 'import'])->name('import');
    Route::post('finish', [InternalMoveController::class, 'finish'])->name('finish');
});
