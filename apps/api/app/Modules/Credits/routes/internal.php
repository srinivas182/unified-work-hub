<?php

declare(strict_types=1);

use App\Modules\Credits\Http\Controllers\InternalCreditsController;
use Illuminate\Support\Facades\Route;

Route::put('groups/{group}/credits/topups/{reference}', [InternalCreditsController::class, 'topUp'])->whereUuid('group')->where('reference', '[A-Za-z0-9-]{1,80}')->name('groups.credits.topup');
