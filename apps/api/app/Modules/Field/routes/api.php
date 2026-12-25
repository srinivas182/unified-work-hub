<?php

declare(strict_types=1);

use App\Modules\Field\Http\Controllers\FieldController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('jobs/{job}/visits', [FieldController::class, 'forJob'])->whereUuid('job')->name('field.visits.index');
    Route::post('jobs/{job}/visits', [FieldController::class, 'add'])->whereUuid('job')->middleware('throttle:120,1')->name('field.visits.store');
    Route::patch('visits/{visit}', [FieldController::class, 'update'])->whereUuid('visit')->middleware('throttle:240,1')->name('field.visits.update');
    Route::delete('visits/{visit}', [FieldController::class, 'remove'])->whereUuid('visit')->name('field.visits.destroy');
    Route::post('visits/{visit}/step', [FieldController::class, 'step'])->whereUuid('visit')->middleware('throttle:240,1')->name('field.visits.step');
    Route::get('field/board', [FieldController::class, 'board'])->name('field.board');
    Route::post('field/route-order', [FieldController::class, 'routeOrder'])->middleware('throttle:60,1')->name('field.route');
    Route::get('field/my-visits', [FieldController::class, 'mine'])->name('field.mine');
});
