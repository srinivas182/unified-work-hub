<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/* Sprint 31A (penetration test): every HQ action checks the staff member's role. */
it('checks the HQ role in every HQ action', function (): void {
    $open = ['api/v1/hq/sign-in', 'api/v1/hq/sign-out', 'api/v1/hq/me', 'api/v1/hq/two-factor', 'api/v1/hq/two-factor/confirm', 'api/v1/hq/webhooks/paystack', 'api/v1/hq/webhooks/stripe',
        // Sprint 54A-2: each staff member's own passkeys, like their own two-step set-up.
        'api/v1/hq/sign-in/passkey/options', 'api/v1/hq/sign-in/passkey', 'api/v1/hq/passkeys', 'api/v1/hq/passkeys/options', 'api/v1/hq/passkeys/{passkey}'];
    $hq = collect(Router::getRoutes()->getRoutes())->filter(fn (Route $r): bool => str_starts_with($r->uri(), 'api/v1/hq/') && ! in_array($r->uri(), $open, true));
    expect($hq->count())->toBeGreaterThan(30);
    $unchecked = $hq
        ->filter(function (Route $r): bool {
            $action = $r->getActionName();
            [$class, $method] = str_contains($action, '@') ? explode('@', $action) : [$action, '__invoke'];
            $source = (string) file_get_contents((new ReflectionMethod($class, $method))->getFileName());
            $m = new ReflectionMethod($class, $method);
            $body = implode("\n", array_slice(explode("\n", $source), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));

            return ! str_contains($body, 'authorize(') && ! str_contains($body, '->manager()');
        })->map(fn (Route $r): string => $r->uri())->values()->all();

    expect($unchecked)->toBe([]);
});
