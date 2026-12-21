<?php

declare(strict_types=1);

use App\Modules\Platform\Http\Controllers\InternalFeatureController;
use Illuminate\Support\Facades\Route;

Route::put('groups/{group}/features', [InternalFeatureController::class, 'update'])->whereUuid('group')->name('groups.features');
