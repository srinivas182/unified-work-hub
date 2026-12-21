<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Features\FeatureFlags;
use App\Support\Security\ConfigSigningKeys;
use App\Support\Security\SigningKeys;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Cells accept internal requests only from the control plane. The
        // ControlPlane module rebinds this to per-cell keys on the control plane.
        $this->app->singletonIf(SigningKeys::class, ConfigSigningKeys::class);
    }

    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing attributes
        // during development and tests; never throw in production.
        Model::shouldBeStrict(! $this->app->isProduction());

        FeatureFlags::define();

        // Default API rate limit: per signed-in user, otherwise per IP address.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
