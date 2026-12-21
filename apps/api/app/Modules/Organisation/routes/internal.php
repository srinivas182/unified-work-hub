<?php

declare(strict_types=1);

use App\Modules\Organisation\Http\Controllers\InternalGroupController;
use Illuminate\Support\Facades\Route;

Route::put('groups/{group}/status', [InternalGroupController::class, 'status'])->whereUuid('group')->name('groups.status');
