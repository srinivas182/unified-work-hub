<?php

declare(strict_types=1);

use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Documents\Http\Controllers\SigningController;
use App\Modules\Documents\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    // Public signing (the personal link is the key; a one-time code confirms it's the signer).
    Route::middleware('throttle:signing')->group(function (): void {
        Route::get('sign/{token}', [SigningController::class, 'show'])->name('sign.show');
        Route::get('sign/{token}/document', [SigningController::class, 'file'])->name('sign.file');
        Route::post('sign/{token}/code', [SigningController::class, 'code'])->name('sign.code');
        Route::post('sign/{token}', [SigningController::class, 'sign'])->name('sign.sign');
        Route::post('sign/{token}/decline', [SigningController::class, 'decline'])->name('sign.decline');
    });

    Route::get('documents/{document}/file', [DocumentController::class, 'file'])->whereUuid('document')->middleware(['signed', 'throttle:60,1'])->name('documents.file');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:jobs')->name('documents.store');
        Route::post('documents/upload', [DocumentController::class, 'upload'])->middleware('throttle:uploads')->name('documents.upload');
        Route::get('documents/{document}', [DocumentController::class, 'show'])->whereUuid('document')->name('documents.show');
        Route::post('documents/{document}/send', [DocumentController::class, 'send'])->whereUuid('document')->middleware('throttle:invitations')->name('documents.send');
        Route::post('documents/{document}/finish', [DocumentController::class, 'finishAgain'])->whereUuid('document')->middleware('throttle:20,1')->name('documents.finish');
        Route::post('documents/{document}/void', [DocumentController::class, 'void'])->whereUuid('document')->name('documents.void');
        Route::get('documents/{document}/link', [DocumentController::class, 'link'])->whereUuid('document')->name('documents.link');

        Route::get('document-templates', [TemplateController::class, 'index'])->name('document-templates.index');
        Route::post('document-templates', [TemplateController::class, 'store'])->name('document-templates.store');
        Route::put('document-templates/{template}', [TemplateController::class, 'update'])->whereUuid('template')->name('document-templates.update');
        Route::delete('document-templates/{template}', [TemplateController::class, 'destroy'])->whereUuid('template')->name('document-templates.destroy');
    });
});
