<?php

declare(strict_types=1);

use App\Support\Http\EdgeClientAddress;
use App\Support\Http\ProblemDetails;
use App\Support\Http\RequireHumanCheck;
use App\Support\Http\RequireRecentAuth;
use App\Support\Http\ScanUploads;
use App\Support\Http\SecurityHeaders;
use App\Support\Http\ThrottlePerRoute;
use App\Support\Security\VerifyInternalRequest;
use App\Support\Tenancy\ClearTenantContext;
use App\Support\Tenancy\ResolveTenantFromHost;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/*
 * The API is API-only: no web routes, no views. Module routes are mounted
 * under /api/v1 by App\Providers\ModuleServiceProvider.
 */
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->prependToGroup('api', ClearTenantContext::class);
        // Sprint 54C: every uploaded file is checked for malware first.
        $middleware->appendToGroup('api', ScanUploads::class);
        // Web sign-in uses first-party session cookies with CSRF protection (ADR-0014).
        $middleware->statefulApi();
        $middleware->throttleApi();

        $middleware->group('internal', [ClearTenantContext::class, VerifyInternalRequest::class]);
        $middleware->alias(['throttle' => ThrottlePerRoute::class, 'tenant' => ResolveTenantFromHost::class, 'recent-auth' => RequireRecentAuth::class, 'human-check' => RequireHumanCheck::class]);

        // Behind Cloudflare and the DigitalOcean load balancer (ADR-0016). Their
        // host and scheme headers are trusted; the visitor's address is not
        // (anyone can send X-Forwarded-For). It comes signed from the edge
        // instead (Sprint 54A, ADR-0150).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PREFIX);
        $middleware->prepend(EdgeClientAddress::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*', 'internal/*') || $request->expectsJson(),
        );
        $exceptions->render(fn (Throwable $e, Request $request) => ProblemDetails::render($e, $request));
    })->create();
