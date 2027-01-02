<?php

declare(strict_types=1);

use App\Modules\Hq\Http\Controllers\CellBillingController;
use App\Modules\Hq\Http\Controllers\FeedbackInboxController;
use App\Modules\Hq\Http\Controllers\PlatformController;
use App\Modules\Hq\Http\Controllers\SecurityAlertController;
use App\Modules\Hq\Http\Controllers\TemplateFeedController;
use App\Modules\Hq\Http\Controllers\WebsiteBotController;
use Illuminate\Support\Facades\Route;

Route::get('templates/industry-packs', [TemplateFeedController::class, 'industryPacks'])->name('hq.templates.industry-packs');
Route::put('feedback/{item}', [FeedbackInboxController::class, 'receive'])->whereUuid('item')->name('hq.feedback.receive');
Route::get('platform/settings', [PlatformController::class, 'feed'])->name('hq.platform.feed');
// Sprint 30E: the website bot's unanswered questions and demo bookings.
Route::put('website/questions', [WebsiteBotController::class, 'receiveQuestion'])->name('hq.website.questions');
Route::put('website/demo-requests/{demo}', [WebsiteBotController::class, 'receiveDemo'])->whereUuid('demo')->name('hq.website.demo');

// Sprint 54D: security alerts from the cells.
Route::put('security-alerts/{alert}', [SecurityAlertController::class, 'receive'])->whereUuid('alert')->name('hq.security-alerts.receive');

// A workspace's billing, for its own cell (Sprint 29C).
Route::prefix('billing/groups/{group}')->whereUuid('group')->name('hq.billing.')->group(function (): void {
    Route::get('/', [CellBillingController::class, 'show'])->name('show');
    Route::post('quote', [CellBillingController::class, 'quote'])->name('quote');
    Route::post('checkout', [CellBillingController::class, 'checkout'])->name('checkout');
    Route::post('confirm', [CellBillingController::class, 'confirm'])->name('confirm');
    Route::post('payment-method', [CellBillingController::class, 'paymentMethod'])->name('payment-method');
    Route::post('cancel', [CellBillingController::class, 'cancel'])->name('cancel');
    Route::post('topup', [CellBillingController::class, 'topUp'])->name('topup');
    Route::post('addons', [CellBillingController::class, 'addAddon'])->name('addons.add');
    Route::post('addons/remove', [CellBillingController::class, 'removeAddon'])->name('addons.remove');
    Route::post('ai-credits', [CellBillingController::class, 'buyAiCredits'])->name('ai-credits');
    Route::get('invoices/{invoice}/pdf', [CellBillingController::class, 'pdf'])->whereUuid('invoice')->name('pdf');
});
