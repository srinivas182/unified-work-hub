<?php

declare(strict_types=1);

use App\Modules\Integrations\Http\Controllers\IntegrationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::put('integrations/{provider}', [IntegrationController::class, 'save'])
        ->whereIn('provider', ['paystack', 'payfast', 'ozow', 'yoco', 'peach', 'ikhokha', 'netcash', 'paypal', 'stripe', 'smtp', 'postmark', 'mailgun', 'stitch', 'xero', 'sage', 'quickbooks', 'simplepay'])
        ->middleware('throttle:20,1')->name('integrations.save');
    Route::post('integrations/connections/{connection}/test', [IntegrationController::class, 'test'])->whereUuid('connection')->middleware('throttle:20,1')->name('integrations.test');
    Route::delete('integrations/connections/{connection}', [IntegrationController::class, 'destroy'])->whereUuid('connection')->name('integrations.destroy');
    Route::post('integrations/test-email', [IntegrationController::class, 'testEmail'])->middleware('throttle:5,1')->name('integrations.test-email');
});
