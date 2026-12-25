<?php

declare(strict_types=1);

use App\Modules\Buddy\Http\Controllers\BuddyController;
use Illuminate\Support\Facades\Route;

// My Buddy (Sprint 47B, ADR-0136).
Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('buddy', [BuddyController::class, 'show'])->name('buddy.show');
    Route::get('buddy/conversations/{conversation}', [BuddyController::class, 'conversation'])->whereUuid('conversation')->name('buddy.conversations.show');
    Route::post('buddy/messages', [BuddyController::class, 'message'])->middleware('throttle:30,1')->name('buddy.messages.store');
    Route::post('buddy/voice', [BuddyController::class, 'voice'])->middleware('throttle:20,1')->name('buddy.voice');
    Route::post('buddy/plans/{plan}/confirm', [BuddyController::class, 'confirm'])->whereUuid('plan')->middleware('throttle:30,1')->name('buddy.plans.confirm');
    Route::post('buddy/plans/{plan}/cancel', [BuddyController::class, 'cancel'])->whereUuid('plan')->name('buddy.plans.cancel');
    Route::put('buddy/nickname', [BuddyController::class, 'nickname'])->name('buddy.nickname');
    Route::put('buddy/settings', [BuddyController::class, 'settings'])->name('buddy.settings');
});
