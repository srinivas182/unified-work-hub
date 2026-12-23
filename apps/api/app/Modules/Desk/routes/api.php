<?php

declare(strict_types=1);

use App\Modules\Desk\Http\Controllers\ClientPortalController;
use App\Modules\Desk\Http\Controllers\DeskController;
use Illuminate\Support\Facades\Route;

// The client's side (Sprint 25B): a public help page per company and a private link per requester.
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('help/{company}', [ClientPortalController::class, 'page'])->whereUuid('company')->name('desk.help.page');
    Route::post('help/{company}', [ClientPortalController::class, 'submit'])->whereUuid('company')->middleware('throttle:6,10')->name('desk.help.submit');
    Route::get('client-links/{token}', [ClientPortalController::class, 'home'])->name('desk.portal.home');
    Route::get('client-links/{token}/tickets/{job}', [ClientPortalController::class, 'ticket'])->whereUuid('job')->name('desk.portal.ticket');
    Route::post('client-links/{token}/tickets/{job}/reply', [ClientPortalController::class, 'reply'])->whereUuid('job')->name('desk.portal.reply');
    Route::post('client-links/{token}/tickets/{job}/rate', [ClientPortalController::class, 'rate'])->whereUuid('job')->name('desk.portal.rate');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('desk/board', [DeskController::class, 'board'])->name('desk.board');
    Route::post('desk/setup', [DeskController::class, 'setup'])->name('desk.setup');
    Route::post('desk/tickets', [DeskController::class, 'store'])->middleware('throttle:jobs')->name('desk.tickets.store');
    Route::get('desk/tickets/{job}', [DeskController::class, 'show'])->whereUuid('job')->name('desk.tickets.show');
    Route::post('desk/tickets/{job}/reply', [DeskController::class, 'reply'])->whereUuid('job')->middleware('throttle:jobs')->name('desk.tickets.reply');
    Route::post('desk/tickets/{job}/job', [DeskController::class, 'makeJob'])->whereUuid('job')->middleware('throttle:jobs')->name('desk.tickets.job');
});
