<?php

declare(strict_types=1);

use App\Modules\Bookings\Http\Controllers\BookingController;
use Illuminate\Support\Facades\Route;

// The public booking page and the client's own link (no account).
Route::middleware(['tenant', 'throttle:booking-page'])->group(function (): void {
    Route::get('book/{company}', [BookingController::class, 'page'])->whereUuid('company')->name('bookings.public.page');
    Route::get('book/{company}/slots', [BookingController::class, 'publicSlots'])->whereUuid('company')->name('bookings.public.slots');
    Route::post('book/{company}', [BookingController::class, 'book'])->whereUuid('company')->middleware('throttle:booking-make')->name('bookings.public.book');
    Route::get('booking-links/{token}', [BookingController::class, 'manage'])->name('bookings.public.manage');
    Route::post('booking-links/{token}/cancel', [BookingController::class, 'cancelByClient'])->middleware('throttle:booking-make')->name('bookings.public.cancel');
    Route::post('booking-links/{token}/move', [BookingController::class, 'moveByClient'])->middleware('throttle:booking-make')->name('bookings.public.move');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('bookings', [BookingController::class, 'bookForClient'])->middleware('throttle:60,1')->name('bookings.store');
    Route::delete('bookings/{booking}', [BookingController::class, 'cancel'])->whereUuid('booking')->name('bookings.cancel');
    Route::get('bookings/slots', [BookingController::class, 'slots'])->name('bookings.slots');
    Route::get('bookings/setup', [BookingController::class, 'setup'])->name('bookings.setup');
    Route::put('bookings/page', [BookingController::class, 'savePage'])->middleware('throttle:60,1')->name('bookings.page');
    Route::post('bookings/services', [BookingController::class, 'saveService'])->middleware('throttle:60,1')->name('bookings.services.store');
    Route::patch('bookings/services/{service}', [BookingController::class, 'saveService'])->whereUuid('service')->middleware('throttle:60,1')->name('bookings.services.update');
});
