<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\BillingSetupController;
use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\PublicInvoiceController;
use App\Modules\Billing\Http\Controllers\PublicQuoteController;
use App\Modules\Billing\Http\Controllers\QuoteController;
use App\Modules\Billing\Http\Controllers\RecurringInvoiceController;
use App\Modules\Billing\Http\Controllers\StatementController;
use Illuminate\Support\Facades\Route;

// The client's quote page: the personal link is the key (Sprint 22B).
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('quote-links/{token}', [PublicQuoteController::class, 'show'])->name('billing.public.show');
    Route::get('quote-links/{token}/pdf', [PublicQuoteController::class, 'pdf'])->name('billing.public.pdf');
    Route::post('quote-links/{token}/accept', [PublicQuoteController::class, 'accept'])->name('billing.public.accept');
    Route::post('quote-links/{token}/decline', [PublicQuoteController::class, 'decline'])->name('billing.public.decline');
    Route::post('quote-links/{token}/questions', [PublicQuoteController::class, 'ask'])->name('billing.public.ask');
    Route::get('invoice-links/{token}', [PublicInvoiceController::class, 'show'])->name('billing.public-invoice.show');
    Route::get('invoice-links/{token}/pdf', [PublicInvoiceController::class, 'pdf'])->name('billing.public-invoice.pdf');
    Route::post('invoice-links/{token}/pay', [PublicInvoiceController::class, 'pay'])->name('billing.public-invoice.pay');
    Route::get('invoice-links/{token}/returned', [PublicInvoiceController::class, 'returned'])->name('billing.public-invoice.returned');
});

// Payment providers' notifications: verified by signature and with the provider (Sprint 22D).
Route::middleware(['tenant', 'throttle:api'])->group(function (): void {
    Route::post('billing/webhooks/paystack', [PublicInvoiceController::class, 'paystack'])->name('billing.webhooks.paystack');
    Route::post('billing/webhooks/payfast/{attempt}', [PublicInvoiceController::class, 'payfast'])->whereUuid('attempt')->name('billing.webhooks.payfast');
    // Sprint 56B: every other provider, per attempt or per company.
    Route::post('billing/webhooks/{provider}/{attempt?}', [PublicInvoiceController::class, 'webhook'])
        ->whereIn('provider', ['yoco', 'ozow', 'peach', 'ikhokha', 'netcash', 'stripe', 'paypal'])->whereUuid('attempt')->name('billing.webhooks.provider');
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
    Route::post('billing/quotes/{quote}/answer', [QuoteController::class, 'answer'])->whereUuid('quote')->middleware('throttle:invitations')->name('billing.quotes.answer');
    Route::post('billing/quotes/{quote}/submit', [QuoteController::class, 'submit'])->whereUuid('quote')->name('billing.quotes.submit');
    Route::post('billing/quotes/{quote}/send', [QuoteController::class, 'send'])->whereUuid('quote')->middleware('throttle:invitations')->name('billing.quotes.send');
    Route::get('billing/quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->whereUuid('quote')->middleware('throttle:60,1')->name('billing.quotes.pdf');
    Route::delete('billing/quotes/{quote}', [QuoteController::class, 'destroy'])->whereUuid('quote')->name('billing.quotes.destroy');
    Route::post('billing/quotes/{quote}/invoice', [InvoiceController::class, 'fromQuote'])->whereUuid('quote')->name('billing.quotes.invoice');
    Route::post('billing/quotes/{quote}/deposit', [InvoiceController::class, 'deposit'])->whereUuid('quote')->middleware('throttle:60,1')->name('billing.quotes.deposit');
    // Batch C (ADR-0171): repeating invoices.
    Route::get('billing/repeats', [RecurringInvoiceController::class, 'index'])->name('billing.repeats.index');
    Route::post('billing/invoices/{invoice}/repeat', [RecurringInvoiceController::class, 'store'])->whereUuid('invoice')->middleware('throttle:60,1')->name('billing.invoices.repeat');
    Route::get('billing/repeats/{repeat}', [RecurringInvoiceController::class, 'show'])->whereUuid('repeat')->name('billing.repeats.show');
    Route::put('billing/repeats/{repeat}', [RecurringInvoiceController::class, 'update'])->whereUuid('repeat')->name('billing.repeats.update');
    Route::post('billing/repeats/{repeat}/pause', [RecurringInvoiceController::class, 'pause'])->whereUuid('repeat')->name('billing.repeats.pause');
    Route::post('billing/repeats/{repeat}/resume', [RecurringInvoiceController::class, 'resume'])->whereUuid('repeat')->name('billing.repeats.resume');
    Route::post('billing/repeats/{repeat}/stop', [RecurringInvoiceController::class, 'stop'])->whereUuid('repeat')->name('billing.repeats.stop');
    Route::get('billing/invoices', [InvoiceController::class, 'index'])->name('billing.invoices.index');
    Route::post('billing/invoices', [InvoiceController::class, 'store'])->middleware('throttle:60,1')->name('billing.invoices.store');
    Route::get('billing/statements/schedule', [StatementController::class, 'schedule'])->name('billing.statements.schedule');
    Route::put('billing/statements/schedule', [StatementController::class, 'setSchedule'])->name('billing.statements.schedule.update');
    Route::post('billing/statements/send-all', [StatementController::class, 'sendAll'])->middleware('throttle:invitations')->name('billing.statements.send-all');
    Route::get('billing/statements/{client}', [StatementController::class, 'show'])->whereUuid('client')->name('billing.statements.show');
    Route::get('billing/statements/{client}/pdf', [StatementController::class, 'pdf'])->whereUuid('client')->name('billing.statements.pdf');
    Route::post('billing/statements/{client}/send', [StatementController::class, 'send'])->whereUuid('client')->middleware('throttle:invitations')->name('billing.statements.send');
    Route::get('billing/receivables', [InvoiceController::class, 'receivables'])->name('billing.receivables');
    Route::post('billing/invoices/{invoice}/send', [InvoiceController::class, 'send'])->whereUuid('invoice')->middleware('throttle:invitations')->name('billing.invoices.send');
    Route::post('billing/invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->whereUuid('invoice')->name('billing.invoices.payments.store');
    Route::delete('billing/payments/{payment}', [InvoiceController::class, 'removePayment'])->whereUuid('payment')->name('billing.payments.destroy');
    Route::post('billing/invoices/{invoice}/remind', [InvoiceController::class, 'remind'])->whereUuid('invoice')->middleware('throttle:invitations')->name('billing.invoices.remind');
    Route::get('billing/vat-summary', [InvoiceController::class, 'vat'])->name('billing.vat-summary');
    Route::get('billing/invoices/{invoice}', [InvoiceController::class, 'show'])->whereUuid('invoice')->name('billing.invoices.show');
    Route::put('billing/invoices/{invoice}', [InvoiceController::class, 'update'])->whereUuid('invoice')->middleware('throttle:120,1')->name('billing.invoices.update');
    Route::post('billing/invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->whereUuid('invoice')->name('billing.invoices.issue');
    Route::get('billing/e-invoicing', [InvoiceController::class, 'eInvoicing'])->name('billing.e-invoicing.show');
    Route::get('billing/e-invoicing/export', [InvoiceController::class, 'eInvoicingExport'])->middleware('throttle:20,1')->name('billing.e-invoicing.export');
    Route::get('billing/invoices/{invoice}/e-invoice', [InvoiceController::class, 'eInvoice'])->whereUuid('invoice')->name('billing.invoices.e-invoice');
    Route::get('billing/invoices/{invoice}/e-invoice.xml', [InvoiceController::class, 'eInvoiceXml'])->whereUuid('invoice')->name('billing.invoices.e-invoice.xml');
    Route::post('billing/invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->whereUuid('invoice')->name('billing.invoices.credit');
    Route::get('billing/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereUuid('invoice')->middleware('throttle:60,1')->name('billing.invoices.pdf');
    Route::delete('billing/invoices/{invoice}', [InvoiceController::class, 'destroy'])->whereUuid('invoice')->name('billing.invoices.destroy');
    Route::get('billing/clients/{client}/bill-to', [QuoteController::class, 'billTo'])->whereUuid('client')->name('billing.clients.bill-to');
});
