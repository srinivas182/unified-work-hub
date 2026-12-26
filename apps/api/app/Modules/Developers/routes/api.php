<?php

declare(strict_types=1);

use App\Modules\Developers\Http\Controllers\DeveloperController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('developers/me', [DeveloperController::class, 'me'])->name('developers.me');
    Route::get('developers/openapi.json', [DeveloperController::class, 'spec'])->name('developers.spec');
    Route::get('developers', [DeveloperController::class, 'index'])->name('developers.index');
    Route::post('developers/keys', [DeveloperController::class, 'createKey'])->middleware(['throttle:20,1', 'recent-auth'])->name('developers.keys.store');
    Route::get('developers/keys/{key}/requests', [DeveloperController::class, 'keyRequests'])->whereUuid('key')->name('developers.keys.requests');
    Route::post('developers/keys/{key}/revoke', [DeveloperController::class, 'revokeKey'])->whereUuid('key')->name('developers.keys.revoke');
    Route::post('developers/webhooks', [DeveloperController::class, 'addWebhook'])->middleware(['throttle:20,1', 'recent-auth'])->name('developers.webhooks.store');
    Route::patch('developers/webhooks/{webhook}', [DeveloperController::class, 'changeWebhook'])->whereUuid('webhook')->name('developers.webhooks.update');
    Route::delete('developers/webhooks/{webhook}', [DeveloperController::class, 'removeWebhook'])->whereUuid('webhook')->name('developers.webhooks.destroy');
    Route::post('developers/webhooks/{webhook}/secret', [DeveloperController::class, 'rotate'])->whereUuid('webhook')->middleware('recent-auth')->name('developers.webhooks.secret');
    Route::post('developers/webhooks/{webhook}/test', [DeveloperController::class, 'test'])->whereUuid('webhook')->middleware('throttle:10,1')->name('developers.webhooks.test');
    Route::get('developers/webhooks/{webhook}/deliveries', [DeveloperController::class, 'deliveries'])->whereUuid('webhook')->name('developers.webhooks.deliveries');
    Route::post('developers/deliveries/{delivery}/resend', [DeveloperController::class, 'resend'])->whereUuid('delivery')->middleware('throttle:10,1')->name('developers.deliveries.resend');
});
