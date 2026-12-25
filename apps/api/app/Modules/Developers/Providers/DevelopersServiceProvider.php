<?php

declare(strict_types=1);

namespace App\Modules\Developers\Providers;

use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Events\PaymentReceived;
use App\Modules\Billing\Events\QuoteAccepted;
use App\Modules\Developers\Console\ExportPublicSpecCommand;
use App\Modules\Developers\Listeners\SendWebhooks;
use App\Modules\Developers\Services\ApiKeys;
use App\Modules\Work\Events\JobClosed;
use App\Modules\Work\Events\JobCreated;
use App\Modules\Work\Events\JobStatusChanged;
use App\Support\Security\ApiKeyCaller;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * The public API (Sprint 45B, ADR-0128): the `uwh-api-key` guard, tried by
 * Sanctum after the web session, and the webhook listeners.
 */
final class DevelopersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['auth.guards.uwh-api-key' => ['driver' => 'uwh-api-key', 'provider' => 'users']]);
        $guards = (array) config('sanctum.guard', ['web']);
        if (! in_array('uwh-api-key', $guards, true)) {
            config(['sanctum.guard' => [...$guards, 'uwh-api-key']]);
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ExportPublicSpecCommand::class]);
        }
        Auth::viaRequest('uwh-api-key', fn (Request $request) => $this->app->make(ApiKeys::class)->userForRequest($request));

        // Each key's requests, for its activity list (route and answer only).
        Event::listen(RequestHandled::class, function (RequestHandled $e): void {
            $caller = $e->request->attributes->get(ApiKeyCaller::ATTRIBUTE);
            $route = $e->request->route()?->getName();
            if ($caller instanceof ApiKeyCaller && is_string($route)) {
                $this->app->make(ApiKeys::class)->log($caller, $e->request->getMethod(), $route, $e->response->getStatusCode());
            }
        });

        Event::listen(JobCreated::class, [SendWebhooks::class, 'jobCreated']);
        Event::listen(JobStatusChanged::class, [SendWebhooks::class, 'jobStatusChanged']);
        Event::listen(JobClosed::class, [SendWebhooks::class, 'jobClosed']);
        Event::listen(InvoiceIssued::class, [SendWebhooks::class, 'invoiceIssued']);
        Event::listen(PaymentReceived::class, [SendWebhooks::class, 'paymentReceived']);
        Event::listen(QuoteAccepted::class, [SendWebhooks::class, 'quoteAccepted']);
    }
}
