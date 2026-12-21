<?php

declare(strict_types=1);

namespace App\Modules\Chat\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ChatServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('chat', fn (Request $r): Limit => Limit::perMinute(120)->by('chat:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
