<?php

declare(strict_types=1);

use App\Modules\Clients\Http\Controllers\ClientController;
use App\Modules\Clients\Http\Controllers\ClientDocumentController;
use App\Modules\Clients\Http\Controllers\ClientPageController;
use Illuminate\Support\Facades\Route;

// Sprint 27A: the client's own page (no account; the private link is the key) and the signed download.
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('client-docs/{token}', [ClientDocumentController::class, 'page'])->name('clients.documents.page');
    Route::post('client-docs/{token}/documents/{document}', [ClientDocumentController::class, 'upload'])->whereUuid('document')->middleware('throttle:uploads')->name('clients.documents.upload');
});
Route::middleware('tenant')->group(function (): void {
    Route::get('client-documents/{document}/file', [ClientDocumentController::class, 'file'])->whereUuid('document')->middleware(['signed', 'throttle:60,1'])->name('clients.documents.file');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('clients/{client}/documents', [ClientDocumentController::class, 'index'])->whereUuid('client')->name('clients.documents.index');
    Route::post('clients/{client}/documents', [ClientDocumentController::class, 'request'])->whereUuid('client')->middleware('throttle:30,1')->name('clients.documents.request');
    Route::post('client-documents/{document}/accept', [ClientDocumentController::class, 'accept'])->whereUuid('document')->name('clients.documents.accept');
    Route::post('client-documents/{document}/reject', [ClientDocumentController::class, 'reject'])->whereUuid('document')->name('clients.documents.reject');
    Route::get('client-documents/{document}/link', [ClientDocumentController::class, 'fileLink'])->whereUuid('document')->name('clients.documents.link');
    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::post('clients/import', [ClientController::class, 'import'])->middleware('throttle:uploads')->name('clients.import');
    Route::put('clients/{client}', [ClientController::class, 'update'])->whereUuid('client')->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->whereUuid('client')->name('clients.destroy');
    Route::post('clients/{client}/restore', [ClientController::class, 'restore'])->whereUuid('client')->name('clients.restore');
    Route::get('clients/{client}', [ClientPageController::class, 'show'])->whereUuid('client')->name('clients.show');
    Route::post('clients/{client}/activities', [ClientPageController::class, 'log'])->whereUuid('client')->middleware('throttle:60,1')->name('clients.activities.store');
    Route::delete('clients/{client}/activities/{activity}', [ClientPageController::class, 'removeActivity'])->whereUuid(['client', 'activity'])->name('clients.activities.destroy');
    Route::post('clients/{client}/contacts', [ClientPageController::class, 'storeContact'])->whereUuid('client')->name('clients.contacts.store');
    Route::put('clients/{client}/contacts/{contact}', [ClientPageController::class, 'updateContact'])->whereUuid(['client', 'contact'])->name('clients.contacts.update');
    Route::delete('clients/{client}/contacts/{contact}', [ClientPageController::class, 'destroyContact'])->whereUuid(['client', 'contact'])->name('clients.contacts.destroy');
});
