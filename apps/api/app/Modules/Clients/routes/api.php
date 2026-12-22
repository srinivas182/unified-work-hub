<?php

declare(strict_types=1);

use App\Modules\Clients\Http\Controllers\ClientController;
use App\Modules\Clients\Http\Controllers\ClientPageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::post('clients/import', [ClientController::class, 'import'])->middleware('throttle:uploads')->name('clients.import');
    Route::put('clients/{client}', [ClientController::class, 'update'])->whereUuid('client')->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->whereUuid('client')->name('clients.destroy');
    Route::get('clients/{client}', [ClientPageController::class, 'show'])->whereUuid('client')->name('clients.show');
    Route::post('clients/{client}/activities', [ClientPageController::class, 'log'])->whereUuid('client')->middleware('throttle:60,1')->name('clients.activities.store');
    Route::delete('clients/{client}/activities/{activity}', [ClientPageController::class, 'removeActivity'])->whereUuid(['client', 'activity'])->name('clients.activities.destroy');
    Route::post('clients/{client}/contacts', [ClientPageController::class, 'storeContact'])->whereUuid('client')->name('clients.contacts.store');
    Route::put('clients/{client}/contacts/{contact}', [ClientPageController::class, 'updateContact'])->whereUuid(['client', 'contact'])->name('clients.contacts.update');
    Route::delete('clients/{client}/contacts/{contact}', [ClientPageController::class, 'destroyContact'])->whereUuid(['client', 'contact'])->name('clients.contacts.destroy');
});
