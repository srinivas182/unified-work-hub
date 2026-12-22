<?php

declare(strict_types=1);

use App\Modules\Clients\Http\Controllers\ClientController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::post('clients/import', [ClientController::class, 'import'])->middleware('throttle:uploads')->name('clients.import');
    Route::put('clients/{client}', [ClientController::class, 'update'])->whereUuid('client')->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->whereUuid('client')->name('clients.destroy');
});
