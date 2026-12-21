<?php

declare(strict_types=1);

namespace App\Modules\Hq\Providers;

use App\Modules\Hq\Console\CreateHqStaff;
use App\Modules\Hq\Http\Middleware\EnsureHqStaff;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class HqServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('hq', EnsureHqStaff::class);
        RateLimiter::for('hq-sign-in', fn (Request $r): Limit => Limit::perMinute(10)->by('hq-sign-in:'.$r->ip()));

        if ($this->app->runningInConsole()) {
            $this->commands([CreateHqStaff::class]);
        }
    }
}
