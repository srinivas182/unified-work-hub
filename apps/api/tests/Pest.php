<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\MembershipContext;
use App\Support\Security\RequestSignature;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\ControlPlaneTestCase;
use Tests\FreshCommittedDatabase;
use Tests\RefreshDatabaseAsOwner;
use Tests\Support\Workspace;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabaseAsOwner::class)->in('Feature')
    ->beforeEach($noStrayRequests = function (): void {
        // No real network calls in tests. The breached-password check knows one
        // breached password, BREACHED_PASSWORD; every other password is clean.
        Http::preventStrayRequests();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response(strtoupper(substr(sha1(BREACHED_PASSWORD), 5)).':12345'),
            'control.uwh.test/internal/v1/directory/*' => Http::response(['status' => 'synced']),
            'control.uwh.test/internal/v1/templates/*' => Http::response(['data' => []]),
            'control.uwh.test/internal/v1/feedback/*' => Http::response(['status' => 'received']),
        ]);
    });

// Performance tests commit their load so timings match production (ADR-0111).
pest()->extend(TestCase::class)->use(FreshCommittedDatabase::class)->in('Performance')->beforeEach($noStrayRequests);

pest()->extend(ControlPlaneTestCase::class)->use(RefreshDatabaseAsOwner::class)->in('ControlPlane');

pest()->extend(TestCase::class)->in('Unit');

const BREACHED_PASSWORD = 'password1234';

/** The shared sign-up address in tests. */
function sharedUrl(string $path): string
{
    return 'http://app.'.config('uwh.platform_domain').'/api/v1/'.ltrim($path, '/');
}

/** A current code from a TOTP secret. */
function totp(string $secret, int $offsetSteps = 0): string
{
    $google2fa = new Google2FA;

    return $google2fa->oathTotp($secret, (int) floor(time() / 30) + $offsetSteps);
}

/** Web sign-in on a workspace's address, as the web app would send it. */
function signInWeb(Workspace $ws, string $identifier, string $password = UserFactory::PASSWORD): TestResponse
{
    return test()->withHeader('Origin', 'http://'.$ws->host())
        ->postJson($ws->url('auth/sign-in'), ['identifier' => $identifier, 'password' => $password]);
}

/** Signs in as someone else in the same test (fresh session). */
function actAs(Workspace $ws, User $user): TestResponse
{
    test()->flushSession();
    app('auth')->forgetGuards();

    return signInWeb($ws, (string) $user->email)->assertOk();
}

/** A signed call from the control plane to this cell (ADR-0015). */
function fromControlPlane(string $method, string $path, array $body = [], ?string $key = null): TestResponse
{
    $json = json_encode($body, JSON_THROW_ON_ERROR);
    $headers = RequestSignature::headers('control-plane', $key ?? (string) config('uwh.control_plane.key'), $method, $path, $json);

    return test()->call($method, $path, [], [], [], collect($headers)
        ->mapWithKeys(fn (string $v, string $k): array => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])
        ->merge(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'])->all(), $json);
}

/** A JSON call to the current test's workspace, from its own origin. */
function api(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->json($method, test()->ws->url($path), $body);
}

/** Runs as a person, the way the `member` middleware sets the context. */
function asPerson(Workspace $ws, string $userId, Closure $callback): mixed
{
    $tenancy = app(TenantContextManager::class);
    $tenancy->set(new TenantContext($ws->group->id));
    expect(app(MembershipContext::class)->applyFor($userId))->toBeTrue();

    try {
        return $callback();
    } finally {
        $tenancy->clear();
    }
}
