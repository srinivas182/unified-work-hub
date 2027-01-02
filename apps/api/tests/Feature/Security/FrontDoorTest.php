<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\KnownDevice;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Notifications\SignInAttacked;
use App\Modules\Identity\Services\TwoFactorPolicy;
use App\Support\Http\EdgeClientAddress;
use App\Support\Security\HumanCheck;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 54A (ADR-0150), the front door: the visitor's real address comes
 * signed from the edge, so a fake X-Forwarded-For can't dodge limits; one
 * account can't be guessed at from a thousand machines; Cloudflare's human
 * check after a few misses; owners, admins, finance and HR must use two-step.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create();
    $this->origin = 'http://'.$this->ws->host();
});

/** A sign-in as it arrives from the edge, from this address. */
function signInFrom(string $ip, string $password, ?string $email = null, array $extra = [], array $cookies = []): TestResponse
{
    $email ??= (string) test()->ws->owner->email;
    $header = EdgeClientAddress::sign($ip, time() + 60, (string) config('uwh.edge.key'));
    test()->flushSession();
    app('auth')->forgetGuards();

    return test()->withHeaders(['Origin' => test()->origin, EdgeClientAddress::HEADER => $header, 'X-Forwarded-For' => '198.51.100.7'])
        ->withCredentials()->withCookies($cookies)->postJson(test()->ws->url('auth/sign-in'), ['identifier' => $email, 'password' => $password] + $extra);
}

it('reads the same signature as the edge worker (shared test vector)', function (): void {
    expect(EdgeClientAddress::sign('196.25.1.200', 1893456000, 'uwh-test-vector-key-0123456789abcdef'))
        ->toBe('v1.eyJpcCI6IjE5Ni4yNS4xLjIwMCIsImV4cCI6MTg5MzQ1NjAwMH0.d3rdNPfy_2FpAGWqj2dyQkjuLW41S3cBQbAOqS-RNUg');
    $key = (string) config('uwh.edge.key');
    expect(EdgeClientAddress::verify(EdgeClientAddress::sign('196.25.1.200', time() + 60, $key), $key))->toBe('196.25.1.200')
        ->and(EdgeClientAddress::verify(EdgeClientAddress::sign('196.25.1.200', time() - 1, $key), $key))->toBeNull()   // expired
        ->and(EdgeClientAddress::verify(EdgeClientAddress::sign('196.25.1.200', time() + 60, 'another-key'), $key))->toBeNull()
        ->and(EdgeClientAddress::verify('v1.forged.forged', $key))->toBeNull();
});

it('ignores a faked X-Forwarded-For: changing it no longer dodges the limit', function (): void {
    $codes = [];
    for ($i = 0; $i < 7; $i++) {
        test()->flushSession();
        app('auth')->forgetGuards();
        $codes[] = $this->withHeaders(['Origin' => $this->origin, 'X-Forwarded-For' => "203.0.113.{$i}"])
            ->postJson($this->ws->url('auth/sign-in'), ['identifier' => (string) $this->ws->owner->email, 'password' => "wrong-{$i}"])->status();
    }
    expect($codes)->toBe([422, 422, 422, 422, 422, 429, 429]);
});

it('caps one account at 10 misses whatever the address, tells the person, and lets their own device in', function (): void {
    $device = str_repeat('d', 40);
    KnownDevice::create(['user_id' => $this->ws->owner->id, 'device_hash' => hash('sha256', $device), 'label' => 'Chrome', 'last_seen_at' => now()]);

    for ($i = 1; $i <= 10; $i++) {
        signInFrom("203.0.113.{$i}", 'wrong-password')->assertStatus(422);
    }
    signInFrom('203.0.113.99', 'wrong-password')->assertStatus(429)->assertJsonPath('type', fn ($t) => str_ends_with((string) $t, 'account-attempts'));
    // Even the right password waits, from a new machine…
    signInFrom('203.0.113.100', UserFactory::PASSWORD)->assertStatus(429);
    Notification::assertSentTo($this->ws->owner, SignInAttacked::class);
    // …but the person's own browser gets straight in.
    signInFrom('196.25.1.200', UserFactory::PASSWORD, cookies: ['uwh_device' => $device])->assertOk();

    // Another account isn't affected.
    $other = $this->ws->addMember('staff', 'Gatsheni Holdings');
    signInFrom('203.0.113.101', UserFactory::PASSWORD, (string) $other->email)->assertOk();
});

it('asks for the human check after 3 misses when HQ has set its keys, and passes with a good token', function (): void {
    config(['uwh.human_check.site_key' => '0x4AAAAAAAtest', 'uwh.human_check.secret' => 'secret']);
    Http::fake([HumanCheck::VERIFY_URL => fn (ClientRequest $r) => Http::response(['success' => $r['response'] === 'good-token'])]);
    for ($i = 1; $i <= 3; $i++) {
        signInFrom("203.0.113.{$i}", 'wrong-password')->assertStatus(422)->assertJsonPath('type', fn ($t) => str_ends_with((string) $t, 'sign-in-failed'));
    }
    signInFrom('203.0.113.4', UserFactory::PASSWORD)->assertStatus(422)
        ->assertJsonPath('type', fn ($t) => str_ends_with((string) $t, 'human-check'))->assertJsonPath('site_key', '0x4AAAAAAAtest');
    signInFrom('203.0.113.5', UserFactory::PASSWORD, extra: ['human_check' => 'bad-token'])->assertStatus(422);
    signInFrom('203.0.113.6', UserFactory::PASSWORD, extra: ['human_check' => 'good-token'])->assertOk();
});

it('refuses requests that went round the edge in production, but lets internal calls and health checks through', function (): void {
    config(['uwh.edge.require_client' => true]);
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('auth/options'))->assertForbidden()
        ->assertJsonPath('type', fn ($t) => str_ends_with((string) $t, 'edge-required'));
    $this->getJson('http://'.$this->ws->host().'/api/v1/health')->assertOk();
    signInFrom('196.25.1.200', UserFactory::PASSWORD)->assertOk();
});

it('makes owners, admins, finance and HR use two-step within 7 days; staff are left to the group’s choice', function (): void {
    config(['uwh.identity.privileged_two_factor_from' => '2027-01-01']);
    Carbon::setTestNow('2026-12-20 09:00'); // people who joined before the rule started (not “today”, whenever the test runs)
    $finance = $this->ws->addMember('finance', 'Gatsheni Holdings');
    $staff = $this->ws->addMember('staff', 'Gatsheni Holdings');
    $policy = app(TwoFactorPolicy::class);
    // The owner was made when the test started (today's real date): date their joining before the rule too.
    $this->ws->within(fn () => Membership::query()->where('user_id', $this->ws->owner->id)->update(['created_at' => '2026-12-20 09:00:00']));

    Carbon::setTestNow('2027-01-05 09:00');
    $this->ws->within(fn () => expect($policy->dueAt($finance)?->toDateString())->toBe('2027-01-08')
        ->and($policy->setupRequiredNow($finance))->toBeFalse()
        ->and($policy->dueAt($staff))->toBeNull());

    Carbon::setTestNow('2027-01-09 09:00');
    $this->ws->within(fn () => expect($policy->setupRequiredNow($finance))->toBeTrue()->and($policy->setupRequiredNow($this->ws->owner))->toBeTrue());
    signInFrom('196.25.1.200', UserFactory::PASSWORD, (string) $finance->email)->assertOk()->assertJsonPath('status', 'two_factor_setup_required');
    Carbon::setTestNow();
});

it('has no two-step deadline or banner on a test server with the fixed code (1 Jan 2027)', function (): void {
    config(['uwh.identity.test_two_factor_code' => '123456', 'uwh.identity.privileged_two_factor_from' => now()->toDateString()]);
    $ws = Workspace::create();
    actAs($ws, $ws->owner);
    expect(api('GET', 'me')->json('data.two_factor_due_at'))->toBeNull();
});
