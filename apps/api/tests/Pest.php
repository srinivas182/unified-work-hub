<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\ControlPlaneTestCase;
use Tests\RefreshDatabaseAsOwner;
use Tests\Support\Workspace;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabaseAsOwner::class)->in('Feature')
    ->beforeEach(function (): void {
        // No real network calls in tests. The breached-password check knows one
        // breached password, BREACHED_PASSWORD; every other password is clean.
        Http::preventStrayRequests();
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response(strtoupper(substr(sha1(BREACHED_PASSWORD), 5)).':12345'),
            'control.uwh.test/internal/v1/directory/*' => Http::response(['status' => 'synced']),
        ]);
    });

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
