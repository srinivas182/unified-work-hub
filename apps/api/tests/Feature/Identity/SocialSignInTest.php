<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\SocialAccount;
use App\Support\Features\FeatureFlags;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    config([
        'uwh.inbox.google.client_id' => 'google-client', 'uwh.inbox.google.client_secret' => 'google-secret',
        'uwh.inbox.microsoft.client_id' => 'ms-client', 'uwh.inbox.microsoft.client_secret' => 'ms-secret',
    ]);
    $this->ws = Workspace::create();
    $this->origin = 'http://'.$this->ws->host();
    FeatureFlags::activateForGroup(FeatureFlags::SOCIAL_SIGN_IN, $this->ws->group->id);
    $this->claims = [];

    Http::fake(function (Request $r) {
        $nonce = $this->claims['nonce'] ?? '';
        $claims = $this->claims + ['exp' => time() + 600];
        $token = 'e30.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.sig';

        return str_contains($r->url(), 'token') && $nonce !== ''
            ? Http::response(['access_token' => 'at', 'id_token' => $token, 'expires_in' => 3600])
            : Http::response(['error' => 'unexpected'], 500);
    });
});

/** Starts a sign-in and returns the state and nonce the provider would receive. */
function startSocial(string $provider, string $path = 'auth/social/{p}/start', array $body = []): array
{
    $url = test()->withHeader('Origin', test()->origin)->postJson(test()->ws->url(str_replace('{p}', $provider, $path)), $body)->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($q['redirect_uri'])->toBe('https://app.uwh.test/api/v1/auth/social/relay')
        ->and($q['scope'])->toBe('openid email profile')
        ->and($q['state'])->toStartWith(test()->ws->group->slug.'~');

    return $q;
}

/** Comes back from the provider through the shared relay; returns where the browser ends up. */
function returnFromProvider(array $q, array $claims): string
{
    test()->claims = $claims + ['nonce' => $q['nonce']];
    $target = test()->get('http://app.uwh.test/api/v1/auth/social/relay?'.http_build_query(['state' => $q['state'], 'code' => 'code-1']))
        ->assertRedirect()->headers->get('Location');
    expect($target)->toStartWith('https://'.test()->ws->host().'/api/v1/auth/social/callback?');

    return (string) test()->withHeader('Origin', test()->origin)->get(str_replace('https://', 'http://', $target))->assertRedirect()->headers->get('Location');
}

it('lists the ways to sign in only when switched on and set up', function (): void {
    $this->getJson($this->ws->url('auth/options'))->assertOk()->assertJsonPath('data.providers', ['google', 'microsoft']);

    FeatureFlags::deactivateForGroup(FeatureFlags::SOCIAL_SIGN_IN, $this->ws->group->id);
    $this->getJson($this->ws->url('auth/options'))->assertJsonPath('data.providers', []);
    $this->postJson($this->ws->url('auth/social/google/start'))->assertUnprocessable();
});

it('signs in with a verified Google address that matches, then hands off to two-step sign-in', function (): void {
    $q = startSocial('google');
    $next = returnFromProvider($q, ['aud' => 'google-client', 'sub' => 'g-123', 'email' => strtoupper((string) $this->ws->owner->email), 'email_verified' => true]);
    expect($next)->toStartWith('https://'.$this->ws->host().'/sign-in/continue?code=');

    parse_str((string) parse_url($next, PHP_URL_QUERY), $back);
    $this->postJson($this->ws->url('auth/handoff'), ['code' => $back['code']])->assertOk()->assertJsonPath('status', 'signed_in');
    expect(SocialAccount::query()->where('user_id', $this->ws->owner->id)->value('subject'))->toBe('g-123');
});

it('never matches an unverified Google address, and says nothing about whether an account exists', function (): void {
    $q = startSocial('google');
    $next = returnFromProvider($q, ['aud' => 'google-client', 'sub' => 'g-9', 'email' => $this->ws->owner->email, 'email_verified' => false]);
    expect($next)->toBe('https://'.$this->ws->host().'/sign-in?social=no-match');

    $q = startSocial('google');
    $next = returnFromProvider($q, ['aud' => 'google-client', 'sub' => 'g-10', 'email' => 'nobody@example.com', 'email_verified' => true]);
    expect($next)->toBe('https://'.$this->ws->host().'/sign-in?social=no-match');
});

it('matches Microsoft accounts only after the person connected theirs', function (): void {
    $claims = ['aud' => 'ms-client', 'tid' => 'tenant-1', 'oid' => 'object-1', 'email' => $this->ws->owner->email];
    expect(returnFromProvider(startSocial('microsoft'), $claims))->toContain('/sign-in?social=no-match');

    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
    expect(returnFromProvider(startSocial('microsoft', 'me/social-accounts/{p}'), $claims))->toBe('https://'.$this->ws->host().'/settings/security?connect=done');
    $this->getJson($this->ws->url('me/social-accounts'))->assertJsonPath('data.0.provider', 'microsoft');
    $this->postJson($this->ws->url('auth/sign-out'))->assertOk();
    app('auth')->forgetGuards();

    expect(returnFromProvider(startSocial('microsoft'), $claims))->toContain('/sign-in/continue?code=');
});

it('refuses answers meant for another app, with the wrong nonce, or used twice', function (): void {
    $q = startSocial('google');
    expect(returnFromProvider($q, ['aud' => 'someone-else', 'sub' => 'g-1', 'email' => $this->ws->owner->email, 'email_verified' => true]))
        ->toContain('/sign-in?social=failed');

    $q = startSocial('google');
    $this->claims = ['aud' => 'google-client', 'sub' => 'g-1', 'nonce' => 'not-the-nonce'];
    $target = $this->get('http://app.uwh.test/api/v1/auth/social/relay?'.http_build_query(['state' => $q['state'], 'code' => 'c']))->headers->get('Location');
    expect($this->get(str_replace('https://', 'http://', (string) $target))->headers->get('Location'))->toContain('social=failed');

    // The same state can't be used again.
    expect($this->get(str_replace('https://', 'http://', (string) $target))->headers->get('Location'))->toContain('social=expired');
});

it('won’t let one workspace’s sign-in finish in another', function (): void {
    $q = startSocial('google');
    $other = Workspace::create();
    $this->claims = ['aud' => 'google-client', 'sub' => 'g-1', 'nonce' => $q['nonce']];
    $this->get($other->url('auth/social/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c'])))
        ->assertRedirect()->assertHeader('Location', 'https://'.$other->host().'/sign-in?social=expired');
});

it('still asks for the two-step code after Google when it is on', function (): void {
    $user = UserFactory::new()->create();
    $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
    $this->ws->addMember('member', user: $user);
    $next = returnFromProvider(startSocial('google'), ['aud' => 'google-client', 'sub' => 'g-2', 'email' => $user->email, 'email_verified' => true]);
    parse_str((string) parse_url($next, PHP_URL_QUERY), $back);

    $this->postJson($this->ws->url('auth/handoff'), ['code' => $back['code']])->assertOk()->assertJsonPath('status', 'two_factor_required');
});

it('sends the phone back to the app with a code it swaps for tokens', function (): void {
    $q = startSocial('google', body: ['client' => 'phone']);
    $next = returnFromProvider($q, ['aud' => 'google-client', 'sub' => 'g-3', 'email' => $this->ws->owner->email, 'email_verified' => true]);
    expect($next)->toStartWith('unifiedworkhub://sign-in?code=');
    parse_str((string) parse_url($next, PHP_URL_QUERY), $back);

    $this->postJson($this->ws->url('auth/mobile/handoff'), ['code' => $back['code'], 'device_name' => 'Pixel', 'device_id' => str_repeat('d', 40)])
        ->assertOk()->assertJsonPath('status', 'signed_in')->assertJsonStructure(['tokens' => ['access_token', 'refresh_token']]);
});

it('disconnects an account', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
    returnFromProvider(startSocial('google', 'me/social-accounts/{p}'), ['aud' => 'google-client', 'sub' => 'g-4']);
    $this->deleteJson($this->ws->url('me/social-accounts/google'))->assertNoContent();
    $this->getJson($this->ws->url('me/social-accounts'))->assertJsonCount(0, 'data');
});
