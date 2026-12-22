<?php

declare(strict_types=1);

use App\Modules\Hq\Http\Controllers\TemplateFeedController;
use Illuminate\Support\Facades\Route;

Route::get('templates/industry-packs', [TemplateFeedController::class, 'industryPacks'])->name('hq.templates.industry-packs');
