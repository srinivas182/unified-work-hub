<?php

declare(strict_types=1);

use App\Modules\Accounting\Http\Controllers\AccountController;
use App\Modules\Accounting\Http\Controllers\AgeingController;
use App\Modules\Accounting\Http\Controllers\BankController;
use App\Modules\Accounting\Http\Controllers\BankMatchController;
use App\Modules\Accounting\Http\Controllers\BankReconcileController;
use App\Modules\Accounting\Http\Controllers\BooksController;
use App\Modules\Accounting\Http\Controllers\JournalController;
use App\Modules\Accounting\Http\Controllers\LedgerController;
use App\Modules\Accounting\Http\Controllers\PostingController;
use App\Modules\Accounting\Http\Controllers\ReportController;
use App\Modules\Accounting\Http\Controllers\VatController;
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
    Route::get('accounting/accounts/{account}/ledger', [LedgerController::class, 'account'])->whereUuid('account')->name('accounting.accounts.ledger');

    Route::get('accounting/journals', [JournalController::class, 'index'])->name('accounting.journals.index');
    Route::post('accounting/journals', [JournalController::class, 'store'])->middleware('throttle:jobs')->name('accounting.journals.store');
    Route::get('accounting/journals/{entry}', [JournalController::class, 'show'])->whereUuid('entry')->name('accounting.journals.show');
    Route::post('accounting/journals/{entry}/reverse', [JournalController::class, 'reverse'])->whereUuid('entry')->name('accounting.journals.reverse');
    Route::get('accounting/opening-balances', [JournalController::class, 'openingShow'])->name('accounting.opening.show');
    Route::put('accounting/opening-balances', [JournalController::class, 'opening'])->name('accounting.opening.update');
    Route::get('accounting/trial-balance', [LedgerController::class, 'trialBalance'])->name('accounting.trial-balance');
    Route::get('accounting/group', [LedgerController::class, 'group'])->name('accounting.group');
    Route::get('accounting/mappings', [PostingController::class, 'mappings'])->name('accounting.mappings.index');
    Route::put('accounting/mappings', [PostingController::class, 'map'])->name('accounting.mappings.update');
    Route::get('accounting/posting-issues', [PostingController::class, 'issues'])->name('accounting.posting-issues.index');
    Route::get('accounting/bank-accounts', [BankController::class, 'index'])->name('accounting.bank-accounts.index');
    Route::post('accounting/bank-accounts', [BankController::class, 'store'])->name('accounting.bank-accounts.store');
    Route::put('accounting/bank-accounts/{bankAccount}', [BankController::class, 'update'])->whereUuid('bankAccount')->name('accounting.bank-accounts.update');
    Route::post('accounting/bank-accounts/{bankAccount}/preview', [BankController::class, 'preview'])->whereUuid('bankAccount')->middleware('throttle:30,1')->name('accounting.bank-accounts.preview');
    Route::post('accounting/bank-accounts/{bankAccount}/import', [BankController::class, 'import'])->whereUuid('bankAccount')->middleware('throttle:10,1')->name('accounting.bank-accounts.import');
    Route::get('accounting/bank-accounts/{bankAccount}/lines', [BankController::class, 'lines'])->whereUuid('bankAccount')->name('accounting.bank-accounts.lines');
    Route::get('accounting/bank-accounts/{bankAccount}/imports', [BankController::class, 'imports'])->whereUuid('bankAccount')->name('accounting.bank-accounts.imports');
    Route::delete('accounting/bank-imports/{import}', [BankController::class, 'undoImport'])->whereUuid('import')->name('accounting.bank-imports.destroy');
    Route::post('accounting/bank-lines/{line}/ignore', [BankController::class, 'ignore'])->whereUuid('line')->name('accounting.bank-lines.ignore');
    Route::post('accounting/bank-lines/{line}/restore', [BankController::class, 'restore'])->whereUuid('line')->name('accounting.bank-lines.restore');
    Route::get('accounting/bank-lines/{line}/suggestions', [BankMatchController::class, 'suggestions'])->whereUuid('line')->name('accounting.bank-lines.suggestions');
    Route::post('accounting/bank-lines/{line}/match', [BankMatchController::class, 'match'])->whereUuid('line')->middleware('throttle:jobs')->name('accounting.bank-lines.match');
    Route::post('accounting/bank-lines/{line}/unmatch', [BankMatchController::class, 'unmatch'])->whereUuid('line')->name('accounting.bank-lines.unmatch');
    Route::post('accounting/bank-accounts/{bankAccount}/match-sure', [BankMatchController::class, 'matchSure'])->whereUuid('bankAccount')->middleware('throttle:10,1')->name('accounting.bank-accounts.match-sure');
    Route::get('accounting/bank-rules', [BankMatchController::class, 'rules'])->name('accounting.bank-rules.index');
    Route::post('accounting/bank-rules', [BankMatchController::class, 'storeRule'])->name('accounting.bank-rules.store');
    Route::put('accounting/bank-rules/{rule}', [BankMatchController::class, 'updateRule'])->whereUuid('rule')->name('accounting.bank-rules.update');
    Route::delete('accounting/bank-rules/{rule}', [BankMatchController::class, 'destroyRule'])->whereUuid('rule')->name('accounting.bank-rules.destroy');
    Route::get('accounting/bank-accounts/{bankAccount}/months', [BankReconcileController::class, 'months'])->whereUuid('bankAccount')->name('accounting.bank-accounts.months');
    Route::get('accounting/bank-accounts/{bankAccount}/months/{month}', [BankReconcileController::class, 'month'])->whereUuid('bankAccount')->where('month', '[0-9]{4}-[0-9]{2}')->name('accounting.bank-accounts.month');
    Route::post('accounting/bank-accounts/{bankAccount}/months/{month}/sign-off', [BankReconcileController::class, 'signOff'])->whereUuid('bankAccount')->where('month', '[0-9]{4}-[0-9]{2}')->name('accounting.bank-accounts.sign-off');
    Route::post('accounting/bank-accounts/{bankAccount}/months/{month}/undo', [BankReconcileController::class, 'undo'])->whereUuid('bankAccount')->where('month', '[0-9]{4}-[0-9]{2}')->name('accounting.bank-accounts.undo-sign-off');
    Route::get('accounting/bank-accounts/{bankAccount}/feed', [BankReconcileController::class, 'feed'])->whereUuid('bankAccount')->name('accounting.bank-accounts.feed');
    Route::post('accounting/bank-accounts/{bankAccount}/feed/connect', [BankReconcileController::class, 'connect'])->whereUuid('bankAccount')->middleware('throttle:10,1')->name('accounting.bank-accounts.feed.connect');
    Route::post('accounting/bank-accounts/{bankAccount}/feed/sync', [BankReconcileController::class, 'sync'])->whereUuid('bankAccount')->middleware('throttle:jobs')->name('accounting.bank-accounts.feed.sync');
    Route::delete('accounting/bank-accounts/{bankAccount}/feed', [BankReconcileController::class, 'disconnect'])->whereUuid('bankAccount')->name('accounting.bank-accounts.feed.disconnect');
    Route::post('accounting/bank-feed/complete', [BankReconcileController::class, 'complete'])->middleware('throttle:10,1')->name('accounting.bank-feed.complete');
    Route::get('accounting/ageing/{side}', [AgeingController::class, 'report'])->whereIn('side', ['debtors', 'creditors'])->name('accounting.ageing');
    Route::get('accounting/ageing/{side}/{contact}', [AgeingController::class, 'account'])->whereIn('side', ['debtors', 'creditors'])->whereUuid('contact')->name('accounting.ageing.account');
    Route::get('accounting/vat', [VatController::class, 'index'])->name('accounting.vat.index');
    Route::put('accounting/vat/category', [VatController::class, 'category'])->name('accounting.vat.category');
    Route::get('accounting/vat/{to}', [VatController::class, 'show'])->where('to', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->name('accounting.vat.show');
    Route::post('accounting/vat/{to}/submit', [VatController::class, 'submit'])->where('to', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->name('accounting.vat.submit');
    Route::post('accounting/vat/{to}/undo', [VatController::class, 'undo'])->where('to', '[0-9]{4}-[0-9]{2}-[0-9]{2}')->name('accounting.vat.undo');
    Route::get('accounting/reports/{report}', [ReportController::class, 'show'])->whereIn('report', ['profit-and-loss', 'balance-sheet', 'cash-flow'])->name('accounting.reports.show');
    Route::post('accounting/catch-up', [PostingController::class, 'catchUp'])->middleware('throttle:10,1')->name('accounting.catch-up');
});
