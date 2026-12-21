<?php

declare(strict_types=1);

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Http\Middleware\EnsureMember;
use App\Modules\Identity\Http\Middleware\EnsureSharedHost;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('member', EnsureMember::class);
        $router->aliasMiddleware('shared.host', EnsureSharedHost::class);

        RateLimiter::for('sign-up', fn (Request $r): Limit => Limit::perHour(5)->by('sign-up:'.$r->ip()));
        RateLimiter::for('sign-up-confirm', fn (Request $r): Limit => Limit::perMinutes(10, 10)->by('confirm:'.$r->ip()));
        RateLimiter::for('invitation-open', fn (Request $r): Limit => Limit::perMinute(30)->by('invite-open:'.$r->ip()));
        RateLimiter::for('invitations', fn (Request $r): Limit => Limit::perHour(100)->by('invites:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
    }
}
