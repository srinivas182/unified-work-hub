<?php

declare(strict_types=1);

use App\Modules\Drives\Http\Controllers\DriveController;
use Illuminate\Support\Facades\Route;

// Microsoft and Google send the browser back to one address on the shared app host.
Route::get('drives/oauth/relay', [DriveController::class, 'relay'])->middleware('throttle:30,1')->name('drives.oauth.relay');

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('drives/oauth/callback', [DriveController::class, 'callback'])->middleware('throttle:30,1')->name('drives.oauth.callback');
    Route::get('drives', [DriveController::class, 'status'])->name('drives.status');
    Route::post('drives/connect', [DriveController::class, 'connect'])->middleware('throttle:20,1')->name('drives.connect');
    Route::delete('drives/connection', [DriveController::class, 'disconnect'])->name('drives.disconnect');
    Route::get('drives/browse', [DriveController::class, 'browse'])->middleware('throttle:120,1')->name('drives.browse');
    Route::get('jobs/{job}/drive-files', [DriveController::class, 'links'])->whereUuid('job')->name('drives.links.index');
    Route::post('jobs/{job}/drive-files', [DriveController::class, 'attach'])->whereUuid('job')->middleware('throttle:60,1')->name('drives.links.store');
    Route::delete('drive-files/{link}', [DriveController::class, 'detach'])->whereUuid('link')->name('drives.links.destroy');
    Route::get('drives/copies', [DriveController::class, 'copies'])->name('drives.copies.index');
    Route::put('drives/copies', [DriveController::class, 'setFolder'])->name('drives.copies.update');
    Route::post('drives/copies/{copy}/retry', [DriveController::class, 'retry'])->whereUuid('copy')->middleware('throttle:30,1')->name('drives.copies.retry');
});
