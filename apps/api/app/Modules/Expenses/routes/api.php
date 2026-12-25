<?php

declare(strict_types=1);

use App\Modules\Expenses\Http\Controllers\ExpenseController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    Route::get('expenses/receipt', [ExpenseController::class, 'file'])->middleware(['signed', 'throttle:120,1'])->name('expenses.receipt');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('expenses', [ExpenseController::class, 'store'])->middleware('throttle:60,1')->name('expenses.store');
    Route::post('expenses/receipts', [ExpenseController::class, 'receipt'])->middleware('throttle:expense-receipts')->name('expenses.receipts');
    Route::post('expenses/pay', [ExpenseController::class, 'pay'])->middleware('throttle:30,1')->name('expenses.pay');
    Route::get('expenses/settings', [ExpenseController::class, 'settings'])->name('expenses.settings');
    Route::put('expenses/settings', [ExpenseController::class, 'saveSettings'])->name('expenses.settings.save');
    Route::get('expenses/{claim}', [ExpenseController::class, 'show'])->whereUuid('claim')->name('expenses.show');
    Route::post('expenses/{claim}/withdraw', [ExpenseController::class, 'withdraw'])->whereUuid('claim')->name('expenses.withdraw');
});
