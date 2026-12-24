<?php

declare(strict_types=1);

use App\Modules\Identity\Http\Controllers\InternalSecurityNoticeController;
use Illuminate\Support\Facades\Route;

// Sprint 31D: HQ tells a workspace's owners about a security compromise (signed call).
Route::put('groups/{group}/security-notices/{notice}', [InternalSecurityNoticeController::class, 'store'])->whereUuid('group')->whereUuid('notice')->name('groups.security-notice');
