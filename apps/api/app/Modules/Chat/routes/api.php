<?php

declare(strict_types=1);

use App\Modules\Chat\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('chat/rooms', [ChatController::class, 'index'])->name('chat.rooms.index');
    Route::get('chat/people', [ChatController::class, 'people'])->name('chat.people');
    Route::post('chat/rooms', [ChatController::class, 'store'])->middleware('throttle:jobs')->name('chat.rooms.store');
    Route::patch('chat/rooms/{room}', [ChatController::class, 'update'])->whereUuid('room')->name('chat.rooms.update');
    Route::get('chat/rooms/{room}/messages', [ChatController::class, 'messages'])->whereUuid('room')->name('chat.messages.index');
    Route::post('chat/rooms/{room}/messages', [ChatController::class, 'send'])->whereUuid('room')->middleware('throttle:chat')->name('chat.messages.store');
    Route::post('chat/rooms/{room}/read', [ChatController::class, 'read'])->whereUuid('room')->name('chat.rooms.read');
    Route::patch('chat/messages/{message}', [ChatController::class, 'edit'])->whereUuid('message')->name('chat.messages.update');
    Route::post('chat/messages/{message}/reactions', [ChatController::class, 'react'])->whereUuid('message')->middleware('throttle:chat')->name('chat.messages.react');
    Route::delete('chat/messages/{message}', [ChatController::class, 'destroy'])->whereUuid('message')->name('chat.messages.destroy');
});
