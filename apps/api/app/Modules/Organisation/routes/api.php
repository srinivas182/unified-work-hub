<?php

declare(strict_types=1);

use App\Modules\Organisation\Http\Controllers\AiCreditsController;
use App\Modules\Organisation\Http\Controllers\CompanyController;
use App\Modules\Organisation\Http\Controllers\DomainController;
use App\Modules\Organisation\Http\Controllers\GroupController;
use App\Modules\Organisation\Http\Controllers\ModuleController;
use App\Modules\Organisation\Http\Controllers\SubscriptionController;
use App\Modules\Organisation\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function (): void {
    Route::get('workspace', [WorkspaceController::class, 'show'])->name('workspace.show');
    Route::get('workspace/manifest.webmanifest', [WorkspaceController::class, 'manifest'])->name('workspace.manifest');
    Route::get('workspace/icon.svg', [WorkspaceController::class, 'icon'])->name('workspace.icon');

    Route::middleware(['auth:sanctum', 'member'])->group(function (): void {
        Route::patch('group', [GroupController::class, 'update'])->name('group.update');
        // Paying for the package (Sprint 29C).
        Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
        Route::get('ai-credits', [AiCreditsController::class, 'show'])->name('ai-credits.show');
        Route::get('ai-credits/usage', [AiCreditsController::class, 'usage'])->name('ai-credits.usage');
        Route::post('ai-credits/buy', [AiCreditsController::class, 'buy'])->middleware('throttle:10,1')->name('ai-credits.buy');
        Route::post('subscription/quote', [SubscriptionController::class, 'quote'])->middleware('throttle:60,1')->name('subscription.quote');
        Route::post('subscription/checkout', [SubscriptionController::class, 'checkout'])->middleware('throttle:10,1')->name('subscription.checkout');
        Route::post('subscription/confirm', [SubscriptionController::class, 'confirm'])->middleware('throttle:30,1')->name('subscription.confirm');
        Route::post('subscription/payment-method', [SubscriptionController::class, 'paymentMethod'])->middleware(['throttle:10,1', 'recent-auth'])->name('subscription.payment-method');
        Route::post('subscription/cancel', [SubscriptionController::class, 'cancel'])->middleware(['throttle:10,1', 'recent-auth'])->name('subscription.cancel');
        Route::post('subscription/addons', [SubscriptionController::class, 'addAddon'])->middleware('throttle:10,1')->name('subscription.addons.add');
        Route::post('subscription/addons/remove', [SubscriptionController::class, 'removeAddon'])->middleware(['throttle:10,1', 'recent-auth'])->name('subscription.addons.remove');
        Route::get('subscription/invoices/{invoice}/pdf', [SubscriptionController::class, 'pdf'])->whereUuid('invoice')->name('subscription.pdf');

        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::patch('companies/{company}', [CompanyController::class, 'update'])->whereUuid('company')->name('companies.update');
        Route::post('companies/{company}/archive', [CompanyController::class, 'archive'])->whereUuid('company')->name('companies.archive');
        Route::put('companies/{company}/branding', [CompanyController::class, 'branding'])->whereUuid('company')->name('companies.branding');
        Route::post('companies/{company}/logo', [CompanyController::class, 'storeLogo'])->whereUuid('company')->middleware('throttle:uploads')->name('companies.logo.store');
        Route::delete('companies/{company}/logo', [CompanyController::class, 'destroyLogo'])->whereUuid('company')->name('companies.logo.destroy');

        Route::get('companies/{company}/modules', [ModuleController::class, 'index'])->whereUuid('company')->name('companies.modules.index');
        Route::put('companies/{company}/modules/{module}', [ModuleController::class, 'update'])->whereUuid('company')->where('module', '[a-z][a-z0-9-]*')->name('companies.modules.update');
        Route::post('companies/{company}/modules/{module}/trial', [ModuleController::class, 'trial'])->whereUuid('company')->where('module', '[a-z][a-z0-9-]*')->name('companies.modules.trial');
        Route::put('companies/{company}/modules/{module}/settings', [ModuleController::class, 'settings'])->whereUuid('company')->where('module', '[a-z][a-z0-9-]*')->name('companies.modules.settings');
        Route::post('companies/{company}/domains', [DomainController::class, 'store'])->whereUuid('company')->middleware('throttle:domains')->name('domains.store');
        Route::post('domains/{domain}/check', [DomainController::class, 'check'])->whereUuid('domain')->middleware('throttle:domains')->name('domains.check');
        Route::delete('domains/{domain}', [DomainController::class, 'destroy'])->whereUuid('domain')->name('domains.destroy');
    });
});
