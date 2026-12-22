<?php

declare(strict_types=1);

use App\Modules\Hq\Http\Controllers\FeedbackInboxController;
use App\Modules\Hq\Http\Controllers\PlatformController;
use App\Modules\Hq\Http\Controllers\TemplateFeedController;
use Illuminate\Support\Facades\Route;

Route::get('templates/industry-packs', [TemplateFeedController::class, 'industryPacks'])->name('hq.templates.industry-packs');
Route::put('feedback/{item}', [FeedbackInboxController::class, 'receive'])->whereUuid('item')->name('hq.feedback.receive');
Route::get('platform/settings', [PlatformController::class, 'feed'])->name('hq.platform.feed');
