<?php

declare(strict_types=1);

namespace App\Modules\Work\Providers;

use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Work\Listeners\ShareJobsWithNewGuest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class WorkServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(InvitationAccepted::class, ShareJobsWithNewGuest::class);
        RateLimiter::for('jobs', fn (Request $r): Limit => Limit::perMinute(60)->by('jobs:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
