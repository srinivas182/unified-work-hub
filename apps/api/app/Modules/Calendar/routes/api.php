<?php

declare(strict_types=1);

use App\Modules\Calendar\Http\Controllers\CalendarConnectionController;
use App\Modules\Calendar\Http\Controllers\CalendarController;
use Illuminate\Support\Facades\Route;

Route::get('calendar/oauth/relay', [CalendarConnectionController::class, 'relay'])->middleware('throttle:30,1')->name('calendar.oauth.relay');

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('calendar/oauth/callback', [CalendarConnectionController::class, 'callback'])->middleware('throttle:30,1')->name('calendar.oauth.callback');
    Route::get('calendar/connection', [CalendarConnectionController::class, 'show'])->name('calendar.connection.show');
    Route::post('calendar/connection', [CalendarConnectionController::class, 'connect'])->middleware('throttle:20,1')->name('calendar.connection.connect');
    Route::patch('calendar/connection', [CalendarConnectionController::class, 'update'])->name('calendar.connection.update');
    Route::delete('calendar/connection', [CalendarConnectionController::class, 'destroy'])->name('calendar.connection.destroy');

    Route::get('calendar/events', [CalendarController::class, 'index'])->name('calendar.events.index');
    Route::post('calendar/events', [CalendarController::class, 'store'])->middleware('throttle:jobs')->name('calendar.events.store');
    Route::get('calendar/events/{event}', [CalendarController::class, 'show'])->whereUuid('event')->name('calendar.events.show');
    Route::patch('calendar/events/{event}', [CalendarController::class, 'update'])->whereUuid('event')->name('calendar.events.update');
    Route::delete('calendar/events/{event}', [CalendarController::class, 'destroy'])->whereUuid('event')->name('calendar.events.destroy');
    Route::put('calendar/events/{event}/notes', [CalendarController::class, 'notes'])->whereUuid('event')->name('calendar.events.notes');
});
