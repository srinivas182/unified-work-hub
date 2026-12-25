<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Http\Controllers\ProvisioningController;
use App\Modules\ControlPlane\Http\Controllers\WorkspaceFinderController;
use Illuminate\Support\Facades\Route;

Route::post('workspaces/find', WorkspaceFinderController::class)->middleware('throttle:workspace-finder')->name('workspaces.find');

// The provisioning pipeline (Sprint 47A, ADR-0133), with the cell's ticket.
Route::prefix('provisioning/cells/{cell}')->name('provisioning.')->middleware('throttle:60,1')->group(function (): void {
    Route::post('steps', [ProvisioningController::class, 'step'])->name('steps');
    Route::post('secret', [ProvisioningController::class, 'secret'])->name('secret');
});
