<?php

declare(strict_types=1);

use App\Modules\Workflows\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('workflows', [WorkflowController::class, 'index'])->name('workflows.index');
    Route::post('workflows', [WorkflowController::class, 'store'])->name('workflows.store');
    Route::middleware('throttle:ai')->group(function (): void {
        Route::post('workflows/drafts/text', [WorkflowController::class, 'draftFromText'])->name('workflows.drafts.text');
        Route::post('workflows/drafts/voice', [WorkflowController::class, 'draftFromVoice'])->name('workflows.drafts.voice');
        Route::post('workflows/drafts/inbox-audio', [WorkflowController::class, 'draftFromInboxAudio'])->name('workflows.drafts.inbox-audio');
    });
    Route::get('workflows/{workflow}', [WorkflowController::class, 'show'])->whereUuid('workflow')->name('workflows.show');
    Route::put('workflows/{workflow}/draft', [WorkflowController::class, 'saveDraft'])->whereUuid('workflow')->name('workflows.draft');
    Route::post('workflows/{workflow}/publish', [WorkflowController::class, 'publish'])->whereUuid('workflow')->name('workflows.publish');
    Route::post('workflows/{workflow}/switch', [WorkflowController::class, 'switch'])->whereUuid('workflow')->name('workflows.switch');
    Route::post('workflows/{workflow}/test', [WorkflowController::class, 'test'])->whereUuid('workflow')->middleware('throttle:60,1')->name('workflows.test');
    Route::post('workflows/{workflow}/restore', [WorkflowController::class, 'restore'])->whereUuid('workflow')->name('workflows.restore');
    Route::post('workflows/{workflow}/suggestions', [WorkflowController::class, 'suggest'])->whereUuid('workflow')->middleware('throttle:20,1')->name('workflows.suggest');
    Route::get('workflows/{workflow}/suggestions', [WorkflowController::class, 'suggestions'])->whereUuid('workflow')->name('workflows.suggestions');
    Route::post('workflow-suggestions/{suggestion}/decide', [WorkflowController::class, 'decide'])->whereUuid('suggestion')->name('workflows.suggestions.decide');
    Route::get('workflows/{workflow}/runs', [WorkflowController::class, 'runs'])->whereUuid('workflow')->name('workflows.runs');
    Route::get('jobs/{job}/workflow-runs', [WorkflowController::class, 'jobRuns'])->whereUuid('job')->name('workflows.job-runs');
});
