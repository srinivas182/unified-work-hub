<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Ai\AnthropicModel;
use App\Support\Ai\DocumentReader;
use App\Support\Ai\LanguageModel;
use App\Support\Ai\Transcriber;
use App\Support\Ai\WhisperTranscriber;
use App\Support\Features\FeatureFlags;
use App\Support\Platform\PlatformConfig;
use App\Support\Security\ConfigSigningKeys;
use App\Support\Security\SigningKeys;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Cells accept internal requests only from the control plane. The
        // ControlPlane module rebinds this to per-cell keys on the control plane.
        $this->app->singletonIf(SigningKeys::class, ConfigSigningKeys::class);
        $this->app->bind(LanguageModel::class, AnthropicModel::class);
        $this->app->bind(DocumentReader::class, AnthropicModel::class);
        $this->app->bind(Transcriber::class, WhisperTranscriber::class);
    }

    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing attributes
        // during development and tests; never throw in production.
        Model::shouldBeStrict(! $this->app->isProduction());

        FeatureFlags::define();

        // Platform keys set in the HQ console (ADR-0043), on every request and
        // before every queued job, so changes apply without restarts.
        // Skipped while installing (no app key yet); a cache outage never stops the app.
        if ((string) config('app.key') !== '') {
            $platform = $this->app->make(PlatformConfig::class);
            $platform->applySafely();
            Queue::before(fn () => $platform->applySafely());
        }

        // Default API rate limit: per signed-in person (web session or phone
        // token), otherwise per IP address. Signed-in people get more room:
        // Home and list pages ask for several modules' numbers at once, and the
        // 53G walkthrough hit the old 120 a minute when moving quickly.
        RateLimiter::for('api', function (Request $request): Limit {
            $id = $request->user('sanctum')?->getAuthIdentifier();

            return $id !== null ? Limit::perMinute(300)->by('user:'.$id) : Limit::perMinute(120)->by('ip:'.$request->ip());
        });
        // AI drafting costs money and time: a few a minute per person.
        RateLimiter::for('ai', fn (Request $request): Limit => Limit::perMinute(6)
            ->by('ai:'.($request->user('sanctum')?->getAuthIdentifier() ?? $request->ip())));
    }
}
