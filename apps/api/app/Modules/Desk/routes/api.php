<?php

declare(strict_types=1);

use App\Modules\Desk\Http\Controllers\ArticleController;
use App\Modules\Desk\Http\Controllers\ClientPortalController;
use App\Modules\Desk\Http\Controllers\DeskController;
use Illuminate\Support\Facades\Route;

// The client's side (Sprint 25B): a public help page per company and a private link per requester.
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('help/{company}', [ClientPortalController::class, 'page'])->whereUuid('company')->name('desk.help.page');
    Route::post('help/{company}', [ClientPortalController::class, 'submit'])->whereUuid('company')->middleware(['throttle:6,10', 'human-check'])->name('desk.help.submit');
    Route::get('help/{company}/articles', [ClientPortalController::class, 'articles'])->whereUuid('company')->name('desk.help.articles');
    Route::get('help/{company}/articles/{article}', [ClientPortalController::class, 'article'])->whereUuid('company')->whereUuid('article')->name('desk.help.article');
    Route::post('help/{company}/articles/{article}/vote', [ClientPortalController::class, 'vote'])->whereUuid('company')->whereUuid('article')->middleware('throttle:20,1')->name('desk.help.vote');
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
    Route::post('desk/tickets/{job}/article', [ArticleController::class, 'fromTicket'])->whereUuid('job')->middleware('throttle:ai')->name('desk.tickets.article');
    Route::get('desk/articles/repeats', [ArticleController::class, 'repeats'])->name('desk.articles.repeats');
    Route::post('desk/articles/from-tickets', [ArticleController::class, 'fromTickets'])->middleware('throttle:ai')->name('desk.articles.from-tickets');
    Route::get('desk/tickets/{job}/articles', [ArticleController::class, 'forTicket'])->whereUuid('job')->name('desk.tickets.articles');
    Route::get('desk/articles', [ArticleController::class, 'index'])->name('desk.articles.index');
    Route::post('desk/articles', [ArticleController::class, 'store'])->name('desk.articles.store');
    Route::get('desk/articles/{article}', [ArticleController::class, 'show'])->whereUuid('article')->name('desk.articles.show');
    Route::put('desk/articles/{article}', [ArticleController::class, 'update'])->whereUuid('article')->name('desk.articles.update');
    Route::post('desk/articles/{article}/publish', [ArticleController::class, 'publish'])->whereUuid('article')->name('desk.articles.publish');
    Route::post('desk/tickets/{job}/job', [DeskController::class, 'makeJob'])->whereUuid('job')->middleware('throttle:jobs')->name('desk.tickets.job');
});
