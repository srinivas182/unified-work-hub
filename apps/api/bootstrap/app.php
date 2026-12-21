<?php

declare(strict_types=1);

use App\Support\Http\ProblemDetails;
use App\Support\Http\SecurityHeaders;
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
        // Web sign-in uses first-party session cookies with CSRF protection (ADR-0014).
        $middleware->statefulApi();
        $middleware->throttleApi();

        $middleware->group('internal', [ClearTenantContext::class, VerifyInternalRequest::class]);
        $middleware->alias(['tenant' => ResolveTenantFromHost::class]);

        // Behind Cloudflare and the DigitalOcean load balancer (ADR-0016).
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*', 'internal/*') || $request->expectsJson(),
        );
        $exceptions->render(fn (Throwable $e, Request $request) => ProblemDetails::render($e, $request));
    })->create();
