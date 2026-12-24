<?php

declare(strict_types=1);

use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\BooksController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('accounting/books', [BooksController::class, 'show'])->name('accounting.books.show');
    Route::post('accounting/books', [BooksController::class, 'store'])->name('accounting.books.store');
    Route::post('accounting/books/close', [BooksController::class, 'close'])->name('accounting.books.close');
    Route::post('accounting/books/reopen', [BooksController::class, 'reopen'])->name('accounting.books.reopen');

    Route::get('accounting/accounts', [AccountController::class, 'index'])->name('accounting.accounts.index');
    Route::post('accounting/accounts', [AccountController::class, 'store'])->name('accounting.accounts.store');
    Route::put('accounting/accounts/{account}', [AccountController::class, 'update'])->whereUuid('account')->name('accounting.accounts.update');
    Route::post('accounting/accounts/{account}/archive', [AccountController::class, 'archive'])->whereUuid('account')->name('accounting.accounts.archive');
    Route::post('accounting/accounts/{account}/restore', [AccountController::class, 'restore'])->whereUuid('account')->name('accounting.accounts.restore');
});
