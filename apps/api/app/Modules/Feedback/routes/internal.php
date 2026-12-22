<?php

declare(strict_types=1);

use App\Modules\Feedback\Http\Controllers\InternalFeedbackController;
use Illuminate\Support\Facades\Route;

Route::put('groups/{group}/feedback/{item}', [InternalFeedbackController::class, 'update'])->whereUuid('group')->whereUuid('item')->name('groups.feedback.update');
