<?php

declare(strict_types=1);

use App\Modules\Workflows\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('workflows', [WorkflowController::class, 'index'])->name('workflows.index');
    Route::post('workflows', [WorkflowController::class, 'store'])->name('workflows.store');
    Route::get('workflows/{workflow}', [WorkflowController::class, 'show'])->whereUuid('workflow')->name('workflows.show');
    Route::put('workflows/{workflow}/draft', [WorkflowController::class, 'saveDraft'])->whereUuid('workflow')->name('workflows.draft');
    Route::post('workflows/{workflow}/publish', [WorkflowController::class, 'publish'])->whereUuid('workflow')->name('workflows.publish');
    Route::post('workflows/{workflow}/switch', [WorkflowController::class, 'switch'])->whereUuid('workflow')->name('workflows.switch');
    Route::post('workflows/{workflow}/test', [WorkflowController::class, 'test'])->whereUuid('workflow')->middleware('throttle:60,1')->name('workflows.test');
    Route::get('workflows/{workflow}/runs', [WorkflowController::class, 'runs'])->whereUuid('workflow')->name('workflows.runs');
    Route::get('jobs/{job}/workflow-runs', [WorkflowController::class, 'jobRuns'])->whereUuid('job')->name('workflows.job-runs');
});
