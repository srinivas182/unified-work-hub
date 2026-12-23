<?php

declare(strict_types=1);

use App\Modules\Desk\Http\Controllers\DeskController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('desk/board', [DeskController::class, 'board'])->name('desk.board');
    Route::post('desk/setup', [DeskController::class, 'setup'])->name('desk.setup');
    Route::post('desk/tickets', [DeskController::class, 'store'])->middleware('throttle:jobs')->name('desk.tickets.store');
    Route::get('desk/tickets/{job}', [DeskController::class, 'show'])->whereUuid('job')->name('desk.tickets.show');
    Route::post('desk/tickets/{job}/job', [DeskController::class, 'makeJob'])->whereUuid('job')->middleware('throttle:jobs')->name('desk.tickets.job');
});
