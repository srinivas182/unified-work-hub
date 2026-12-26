<?php

declare(strict_types=1);

use App\Modules\Organisation\Http\Controllers\InternalEntitlementController;
use App\Modules\Organisation\Http\Controllers\InternalGroupController;
use Illuminate\Support\Facades\Route;

Route::put('groups/{group}/status', [InternalGroupController::class, 'status'])->whereUuid('group')->name('groups.status');
Route::put('groups/{group}/stage', [InternalGroupController::class, 'stage'])->whereUuid('group')->name('groups.stage');
Route::put('groups/{group}/entitlements', [InternalEntitlementController::class, 'update'])->whereUuid('group')->name('groups.entitlements');
