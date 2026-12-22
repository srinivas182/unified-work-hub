<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\BillingSetupController;
use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\PublicQuoteController;
use App\Modules\Billing\Http\Controllers\QuoteController;
use Illuminate\Support\Facades\Route;

// The client's quote page: the personal link is the key (Sprint 22B).
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('quote-links/{token}', [PublicQuoteController::class, 'show'])->name('billing.public.show');
    Route::get('quote-links/{token}/pdf', [PublicQuoteController::class, 'pdf'])->name('billing.public.pdf');
    Route::post('quote-links/{token}/accept', [PublicQuoteController::class, 'accept'])->name('billing.public.accept');
    Route::post('quote-links/{token}/decline', [PublicQuoteController::class, 'decline'])->name('billing.public.decline');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('billing/settings', [BillingSetupController::class, 'settings'])->name('billing.settings');
    Route::put('billing/settings', [BillingSetupController::class, 'saveSettings'])->name('billing.settings.update');
    Route::get('billing/items', [BillingSetupController::class, 'items'])->name('billing.items.index');
    Route::post('billing/items', [BillingSetupController::class, 'storeItem'])->middleware('throttle:60,1')->name('billing.items.store');
    Route::patch('billing/items/{item}', [BillingSetupController::class, 'updateItem'])->whereUuid('item')->name('billing.items.update');

    Route::get('billing/quotes', [QuoteController::class, 'index'])->name('billing.quotes.index');
    Route::post('billing/quotes', [QuoteController::class, 'store'])->middleware('throttle:60,1')->name('billing.quotes.store');
    Route::post('billing/quotes/write-lines', [QuoteController::class, 'writeLines'])->middleware('throttle:ai')->name('billing.quotes.write-lines');
    Route::get('billing/quotes/{quote}', [QuoteController::class, 'show'])->whereUuid('quote')->name('billing.quotes.show');
    Route::put('billing/quotes/{quote}', [QuoteController::class, 'update'])->whereUuid('quote')->middleware('throttle:120,1')->name('billing.quotes.update');
    Route::post('billing/quotes/{quote}/duplicate', [QuoteController::class, 'duplicate'])->whereUuid('quote')->name('billing.quotes.duplicate');
    Route::post('billing/quotes/{quote}/submit', [QuoteController::class, 'submit'])->whereUuid('quote')->name('billing.quotes.submit');
    Route::post('billing/quotes/{quote}/send', [QuoteController::class, 'send'])->whereUuid('quote')->middleware('throttle:invitations')->name('billing.quotes.send');
    Route::get('billing/quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->whereUuid('quote')->middleware('throttle:60,1')->name('billing.quotes.pdf');
    Route::delete('billing/quotes/{quote}', [QuoteController::class, 'destroy'])->whereUuid('quote')->name('billing.quotes.destroy');
    Route::post('billing/quotes/{quote}/invoice', [InvoiceController::class, 'fromQuote'])->whereUuid('quote')->name('billing.quotes.invoice');
    Route::get('billing/invoices', [InvoiceController::class, 'index'])->name('billing.invoices.index');
    Route::post('billing/invoices', [InvoiceController::class, 'store'])->middleware('throttle:60,1')->name('billing.invoices.store');
    Route::get('billing/vat-summary', [InvoiceController::class, 'vat'])->name('billing.vat-summary');
    Route::get('billing/invoices/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('billing.invoices.show');
    Route::put('billing/invoices/{invoice}', [InvoiceController::class, 'update'])->whereUuid('invoice')->middleware('throttle:120,1')->name('billing.invoices.update');
    Route::post('billing/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->whereUuid('invoice')->name('billing.invoices.issue');
    Route::post('billing/invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->whereUuid('invoice')->name('billing.invoices.credit');
    Route::get('billing/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereUuid('invoice')->middleware('throttle:60,1')->name('billing.invoices.pdf');
    Route::delete('billing/invoices/{invoice}', [InvoiceController::class, 'destroy'])->whereUuid('invoice')->name('billing.invoices.destroy');
    Route::get('billing/clients/{client}/bill-to', [QuoteController::class, 'billTo'])->whereUuid('client')->name('billing.clients.bill-to');
});
