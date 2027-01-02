<?php

declare(strict_types=1);

use App\Modules\Approvals\Http\Controllers\ApprovalController;
use App\Modules\Approvals\Http\Controllers\ApprovalRuleController;
use App\Modules\Approvals\Http\Controllers\CoverController;
use App\Modules\Approvals\Http\Controllers\QuickApprovalController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    // The personal link from the email is the key; WhatsApp presses arrive through the inbox webhook.
    Route::middleware('throttle:approval-links')->group(function (): void {
        Route::get('approve/{token}', [QuickApprovalController::class, 'show'])->name('approvals.quick.show');
        Route::post('approve/{token}', [QuickApprovalController::class, 'decide'])->name('approvals.quick.decide');
    });

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
        Route::post('approvals', [ApprovalController::class, 'store'])->middleware('throttle:jobs')->name('approvals.store');
        Route::post('approvals/decide-many', [ApprovalController::class, 'decideMany'])->middleware('throttle:jobs')->name('approvals.decide-many');
        Route::get('approvals/{approval}', [ApprovalController::class, 'show'])->whereUuid('approval')->name('approvals.show');
        Route::post('approvals/{approval}/decide', [ApprovalController::class, 'decide'])->whereUuid('approval')->name('approvals.decide');
        Route::post('approvals/{approval}/cancel', [ApprovalController::class, 'cancel'])->whereUuid('approval')->name('approvals.cancel');

        // Batch C (ADR-0171): "While I'm away, send my approvals to…".
        Route::get('approvals/cover', [CoverController::class, 'index'])->name('approvals.cover.index');
        Route::post('approvals/cover', [CoverController::class, 'store'])->middleware('throttle:jobs')->name('approvals.cover.store');
        Route::delete('approvals/cover/{cover}', [CoverController::class, 'destroy'])->whereUuid('cover')->name('approvals.cover.destroy');

        Route::get('approval-rules', [ApprovalRuleController::class, 'index'])->name('approvals.rules.index');
        Route::post('approval-rules', [ApprovalRuleController::class, 'store'])->name('approvals.rules.store');
        Route::get('approval-rules/preview', [ApprovalRuleController::class, 'preview'])->name('approvals.rules.preview');
        Route::put('approval-rules/{rule}', [ApprovalRuleController::class, 'update'])->whereUuid('rule')->name('approvals.rules.update');
        Route::delete('approval-rules/{rule}', [ApprovalRuleController::class, 'destroy'])->whereUuid('rule')->name('approvals.rules.destroy');
    });
});
