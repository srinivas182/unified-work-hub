<?php

declare(strict_types=1);

use App\Modules\Site\Http\Controllers\PublicSiteController;
use App\Modules\Site\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

// The client's pages (no account; the private link is the key).
Route::middleware(['tenant', 'throttle:signing'])->group(function (): void {
    Route::get('variation-links/{token}', [PublicSiteController::class, 'variation'])->name('site.public.variation');
    Route::post('variation-links/{token}/decide', [PublicSiteController::class, 'decide'])->name('site.public.decide');
    Route::get('snag-links/{token}', [PublicSiteController::class, 'snags'])->name('site.public.snags');
    Route::post('snag-links/{token}/sign', [PublicSiteController::class, 'sign'])->name('site.public.sign');
});
Route::middleware('tenant')->group(function (): void {
    Route::get('site/photo', [SiteController::class, 'photo'])->middleware(['signed', 'throttle:120,1'])->name('site.photo');
});

Route::middleware(['tenant', 'auth:sanctum', 'member'])->group(function (): void {
    Route::get('jobs/{job}/variations', [SiteController::class, 'variations'])->whereUuid('job')->name('site.variations.index');
    Route::post('jobs/{job}/variations', [SiteController::class, 'addVariation'])->whereUuid('job')->middleware('throttle:uploads')->name('site.variations.store');
    Route::post('variations/{variation}/send', [SiteController::class, 'sendVariation'])->whereUuid('variation')->name('site.variations.send');
    Route::post('jobs/{job}/variations/invoice', [SiteController::class, 'invoiceVariations'])->whereUuid('job')->middleware('throttle:20,1')->name('site.variations.invoice');
    Route::get('jobs/{job}/site-logs', [SiteController::class, 'logs'])->whereUuid('job')->name('site.logs.index');
    Route::post('jobs/{job}/site-logs', [SiteController::class, 'addLog'])->whereUuid('job')->middleware('throttle:uploads')->name('site.logs.store');
    Route::get('jobs/{job}/snags', [SiteController::class, 'snags'])->whereUuid('job')->name('site.snags.index');
    Route::post('jobs/{job}/snags', [SiteController::class, 'addSnag'])->whereUuid('job')->middleware('throttle:uploads')->name('site.snags.store');
    Route::post('snags/{snag}/fix', [SiteController::class, 'fixSnag'])->whereUuid('snag')->middleware('throttle:uploads')->name('site.snags.fix');
    Route::post('jobs/{job}/snags/signoff', [SiteController::class, 'signoffLink'])->whereUuid('job')->name('site.snags.signoff');
    Route::get('jobs/{job}/inspections', [SiteController::class, 'inspections'])->whereUuid('job')->name('site.inspections.index');
    Route::post('jobs/{job}/inspections', [SiteController::class, 'recordInspection'])->whereUuid('job')->name('site.inspections.store');
    Route::get('site/checklists', [SiteController::class, 'checklists'])->name('site.checklists.index');
    Route::post('site/checklists', [SiteController::class, 'saveChecklist'])->name('site.checklists.save');
});
