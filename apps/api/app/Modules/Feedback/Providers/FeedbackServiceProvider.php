<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Providers;

use App\Modules\Feedback\Privacy\FeedbackPersonalData;
use App\Support\Privacy\PersonalDataSources;
use Illuminate\Support\ServiceProvider;

final class FeedbackServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([FeedbackPersonalData::class], PersonalDataSources::TAG);
    }
}
