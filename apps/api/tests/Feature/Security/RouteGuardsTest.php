<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as Router;

/*
 * Sprint 31A (penetration test): every endpoint anyone can call without
 * signing in is deliberate, limited, and listed here; HQ endpoints are
 * checked in tests/ControlPlane/HqRouteGuardsTest.php.
 */

/** Routes that need no sign-in, and why each is safe. Patterns match the route's uri after api/v1/. */
const PUBLIC_ROUTES = [
    'health' => 'status only', 'health/background' => 'status only',
    'workspace' => 'name and branding for the sign-in page', 'workspace/icon.svg' => 'branding', 'workspace/manifest.webmanifest' => 'branding',
    'auth/*' => 'sign-in, reset and two-step: limited in the services, never reveal whether an account exists',
    'sign-up*' => 'shared host only, limited', 'website/*' => 'shared host only, limited',
    'invitations/open/*' => 'unguessable token, limited', 'invite-links/*' => 'unguessable token, limited',
    'approve/*' => 'signed one-time link, limited',
    'field/reports/*' => 'signed link for the client, 30 days, limited',
    'book/*' => 'public booking page the company switched on, limited',
    '*-links/*' => 'unguessable token, limited', 'client-docs/*' => 'unguessable token, limited', 'sign/*' => 'unguessable token, limited',
    'help/*' => 'public help page of a company that switched it on, limited',
    'supplier-api/*' => 'supplier API key checked in the service, limited',
    'billing/webhooks/*' => 'provider signature verified', 'whatsapp/webhook' => 'Meta signature verified',
    'calendar/oauth/relay' => 'returns only to our own subdomains', 'drives/oauth/relay' => 'returns only to our own subdomains', 'inbox/oauth/relay' => 'returns only to our own subdomains',
    '*/file' => 'signed URL', '*/receipt' => 'signed URL', '*/download' => 'signed URL', '*/photo' => 'signed URL', '*/note' => 'signed URL',
];

/** @return Collection<int, Route> */
function apiRoutes(): Collection
{
    return collect(Router::getRoutes()->getRoutes())->filter(fn (Route $r): bool => str_starts_with($r->uri(), 'api/v1/'));
}

it('lets nobody call an endpoint without signing in unless it’s on the list', function (): void {
    $unlisted = apiRoutes()->filter(function (Route $r): bool {
        $mw = implode(' ', $r->gatherMiddleware());
        if (str_contains($mw, 'auth') || str_contains($mw, 'member') || str_contains($mw, 'hq') || str_starts_with($r->uri(), 'api/v1/hq/')) {
            return false;
        }
        $path = substr($r->uri(), strlen('api/v1/'));
        foreach (array_keys(PUBLIC_ROUTES) as $pattern) {
            if (fnmatch($pattern, $path)) {
                return false;
            }
        }

        return true;
    })->map(fn (Route $r): string => implode('|', $r->methods()).' '.$r->uri())->values()->all();

    expect($unlisted)->toBe([]);
});

it('limits every public endpoint that takes input', function (): void {
    $unlimited = apiRoutes()->filter(function (Route $r): bool {
        $mw = implode(' ', $r->gatherMiddleware());
        $public = ! (str_contains($mw, 'auth') || str_contains($mw, 'member') || str_starts_with($r->uri(), 'api/v1/hq/'));
        $writes = array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];
        // Sign-in, two-step and refresh are limited inside the services (per account and per address).
        $inService = in_array($r->uri(), ['api/v1/auth/sign-in', 'api/v1/auth/two-factor-challenge', 'api/v1/auth/forgot-password',
            'api/v1/auth/mobile/sign-in', 'api/v1/auth/mobile/two-factor-challenge', 'api/v1/auth/mobile/refresh'], true);

        return $public && $writes && ! $inService && ! str_contains($mw, 'throttle') && ! str_contains($mw, 'ThrottleRequests');
    })->map(fn (Route $r): string => $r->uri())->values()->all();

    expect($unlimited)->toBe([]);
});

it('sends the session cookie only over HTTPS in production', function (): void {
    $config = (string) file_get_contents(base_path('../../infra/kubernetes/base/config.yaml'));
    expect($config)->toContain("SESSION_SECURE_COOKIE: 'true'")
        ->and((string) file_get_contents(config_path('session.php')))->toContain("env('SESSION_SECURE_COOKIE', env('APP_ENV') === 'production')");
});
