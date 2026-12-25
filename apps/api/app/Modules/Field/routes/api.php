<?php

declare(strict_types=1);

use App\Modules\Field\Http\Controllers\FieldController;
use Illuminate\Support\Facades\Route;

// The client's service report and the photos (no account; the signed link is the key).
Route::middleware(['tenant', 'signed', 'throttle:signing'])->group(function (): void {
    Route::get('field/reports/{visit}', [FieldController::class, 'sharedReport'])->whereUuid('visit')->name('field.report.shared');
});
Route::middleware('tenant')->group(function (): void {
    Route::get('field/photo', [FieldController::class, 'photo'])->middleware(['signed', 'throttle:120,1'])->name('field.photo');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('field/cards', [FieldController::class, 'cards'])->name('field.cards.index');
    Route::post('field/cards', [FieldController::class, 'saveCard'])->middleware('throttle:60,1')->name('field.cards.store');
    Route::put('field/cards/{card}', [FieldController::class, 'saveCard'])->whereUuid('card')->middleware('throttle:60,1')->name('field.cards.update');
    Route::delete('field/cards/{card}', [FieldController::class, 'deleteCard'])->whereUuid('card')->name('field.cards.destroy');
    Route::get('visits/{visit}/card', [FieldController::class, 'card'])->whereUuid('visit')->name('field.card');
    Route::post('visits/{visit}/report', [FieldController::class, 'report'])->whereUuid('visit')->middleware('throttle:60,1')->name('field.report');
    Route::get('visits/{visit}/report.pdf', [FieldController::class, 'reportPdf'])->whereUuid('visit')->middleware('throttle:30,1')->name('field.report.pdf');
    Route::get('jobs/{job}/visits', [FieldController::class, 'forJob'])->whereUuid('job')->name('field.visits.index');
    Route::post('jobs/{job}/visits', [FieldController::class, 'add'])->whereUuid('job')->middleware('throttle:120,1')->name('field.visits.store');
    Route::patch('visits/{visit}', [FieldController::class, 'update'])->whereUuid('visit')->middleware('throttle:240,1')->name('field.visits.update');
    Route::delete('visits/{visit}', [FieldController::class, 'remove'])->whereUuid('visit')->name('field.visits.destroy');
    Route::post('visits/{visit}/step', [FieldController::class, 'step'])->whereUuid('visit')->middleware('throttle:240,1')->name('field.visits.step');
    Route::get('field/board', [FieldController::class, 'board'])->name('field.board');
    Route::post('field/route-order', [FieldController::class, 'routeOrder'])->middleware('throttle:60,1')->name('field.route');
    Route::get('field/my-visits', [FieldController::class, 'mine'])->name('field.mine');
});
