<?php

declare(strict_types=1);

namespace App\Modules\Chat\Providers;

use App\Modules\Chat\Privacy\ChatPersonalData;
use App\Support\Privacy\PersonalDataSources;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ChatPersonalData::class], PersonalDataSources::TAG);
    }

    public function boot(): void
    {
        RateLimiter::for('chat', fn (Request $r): Limit => Limit::perMinute(120)->by('chat:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
