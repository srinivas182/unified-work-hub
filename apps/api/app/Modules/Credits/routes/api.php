<?php

declare(strict_types=1);

use App\Modules\Credits\Http\Controllers\CreditsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('credits', [CreditsController::class, 'show'])->name('credits.show');
    Route::post('credits/estimate', [CreditsController::class, 'estimate'])->middleware('throttle:120,1')->name('credits.estimate');
    Route::post('credits/topup', [CreditsController::class, 'topUp'])->middleware('throttle:10,1')->name('credits.topup');
    Route::post('credits/move', [CreditsController::class, 'move'])->middleware('throttle:30,1')->name('credits.move');
    Route::put('credits/wallets/{wallet}/settings', [CreditsController::class, 'settings'])->whereUuid('wallet')->name('credits.settings');
    Route::get('credits/wallets/{wallet}/statement', [CreditsController::class, 'statement'])->whereUuid('wallet')->name('credits.statement');
});
