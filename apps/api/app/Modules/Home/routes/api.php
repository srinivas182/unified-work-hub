<?php

declare(strict_types=1);

use App\Modules\Home\Http\Controllers\HomeController;
use App\Modules\Home\Http\Controllers\InsightsController;
use App\Modules\Home\Http\Controllers\SummaryController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('summary/{subject}/{id}', [SummaryController::class, 'show'])->where('subject', '[a-z]{2,20}')->whereUuid('id')->middleware('throttle:240,1')->name('home.summary');
    Route::get('insights/{module}', [InsightsController::class, 'show'])->where('module', '[a-z_-]{2,40}')->middleware('throttle:120,1')->name('home.insights');
    Route::get('dashboard', [HomeController::class, 'dashboard'])->middleware('throttle:120,1')->name('home.dashboard');
    Route::get('search', [HomeController::class, 'search'])->middleware('throttle:60,1')->name('home.search');
    Route::get('me/morning-summary', [HomeController::class, 'preferences'])->name('home.preferences.show');
    Route::put('me/morning-summary', [HomeController::class, 'savePreferences'])->name('home.preferences.save');
    Route::get('me/preferences', [HomeController::class, 'personal'])->name('home.personal.show');
    Route::put('me/preferences', [HomeController::class, 'savePersonal'])->name('home.personal.save');
    Route::put('me/preferences/dashboard', [HomeController::class, 'saveTiles'])->name('home.personal.tiles');
});
