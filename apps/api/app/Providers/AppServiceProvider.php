<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Ai\AiAllowance;
use App\Support\Ai\AnthropicModel;
use App\Support\Ai\DocumentReader;
use App\Support\Ai\LanguageModel;
use App\Support\Ai\MeteredLanguageModel;
use App\Support\Ai\Transcriber;
use App\Support\Ai\WhisperTranscriber;
use App\Support\Features\FeatureFlags;
use App\Support\Files\ClamAvScanner;
use App\Support\Files\MalwareScanner;
use App\Support\Platform\PlatformConfig;
use App\Support\Security\AbuseReportLink;
use App\Support\Security\ConfigSigningKeys;
use App\Support\Security\NewWorkspaceSendingTrust;
use App\Support\Security\ReservedAddressGuard;
use App\Support\Security\SendingLimit;
use App\Support\Security\SendingTrust;
use App\Support\Security\SigningKeys;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The Organisation module binds the package-aware limit on cells; elsewhere the new-workspace limit.
        $this->app->bindIf(SendingTrust::class, NewWorkspaceSendingTrust::class);
        $this->app->bind('uwh.mail.http', fn (): HttpClientInterface => HttpClient::create(['timeout' => 15]));

        // Cells accept internal requests only from the control plane. The
        // ControlPlane module rebinds this to per-cell keys on the control plane.
        $this->app->singletonIf(SigningKeys::class, ConfigSigningKeys::class);
        // Sprint 54B: every AI request counts towards a daily cap.
        $this->app->bind(LanguageModel::class, fn ($app): LanguageModel => new MeteredLanguageModel($app->make(AnthropicModel::class), $app->make(TenantContextManager::class),
            $app->bound(AiAllowance::class) ? $app->make(AiAllowance::class) : null));
        $this->app->bind(DocumentReader::class, AnthropicModel::class);
        $this->app->bind(Transcriber::class, WhisperTranscriber::class);
        $this->app->bind(MalwareScanner::class, ClamAvScanner::class);
    }

    public function boot(): void
    {
        // Email through Brevo's HTTPS API (ADR-0161). The HTTP client is bound so tests can replace it.
        Mail::extend('brevo', fn (array $config): BrevoApiTransport => new BrevoApiTransport(
            (string) ($config['key'] ?? ''),
            $this->app->make('uwh.mail.http'),
        ));

        // Catch lazy loading, silently discarded attributes and missing attributes
        // during development and tests; never throw in production.
        Model::shouldBeStrict(! $this->app->isProduction());

        FeatureFlags::define();
        // Sprint 54B (ADR-0152).
        // A "Report it" link on email sent from our own address, then the daily cap per workspace.
        Event::listen(MessageSending::class, [ReservedAddressGuard::class, 'handle']); // first, so made-up addresses don't count
        Event::listen(MessageSending::class, [AbuseReportLink::class, 'handle']);
        Event::listen(MessageSending::class, [SendingLimit::class, 'handle']);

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
