<?php

declare(strict_types=1);

use App\Modules\Feedback\Http\Controllers\FeedbackController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('feedback', [FeedbackController::class, 'index'])->name('feedback.index');
    Route::post('feedback', [FeedbackController::class, 'store'])->middleware('throttle:jobs')->name('feedback.store');
    Route::get('feedback/similar', [FeedbackController::class, 'similar'])->middleware('throttle:120,1')->name('feedback.similar');
    Route::get('feedback/mine', [FeedbackController::class, 'mine'])->name('feedback.mine');
    Route::get('changelog', [FeedbackController::class, 'changelog'])->name('changelog');
    Route::post('feedback/{item}/vote', [FeedbackController::class, 'vote'])->whereUuid('item')->name('feedback.vote');
    Route::put('feedback/{item}', [FeedbackController::class, 'answer'])->whereUuid('item')->name('feedback.answer');
});
