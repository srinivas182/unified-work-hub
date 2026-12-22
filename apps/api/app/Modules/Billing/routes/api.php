<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\BillingSetupController;
use App\Modules\Billing\Http\Controllers\QuoteController;
use Illuminate\Support\Facades\Route;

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
    Route::delete('billing/quotes/{quote}', [QuoteController::class, 'destroy'])->whereUuid('quote')->name('billing.quotes.destroy');
    Route::get('billing/clients/{client}/bill-to', [QuoteController::class, 'billTo'])->whereUuid('client')->name('billing.clients.bill-to');
});
