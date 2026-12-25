<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Security\PublicHost;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 45C (ADR-0129): single sign-on with the company's own identity
 * provider (Microsoft Entra ID here; Google Workspace and other OpenID
 * Connect providers work the same way).
 */
const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';

beforeEach(function (): void {
    Notification::fake();
    PublicHost::resolveWith(fn (string $host): array => $host === 'idp.internal.example' ? ['10.0.0.9'] : ['20.190.160.1']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->thandi = $this->ws->addMember('staff', 'Ekasi iT Solutions', UserFactory::new()->create(['email' => 'thandi@ekasi.co.za', 'name' => 'Thandi']));
    $this->claims = [];
    $issuer = 'https://login.microsoftonline.com/'.TENANT.'/v2.0';
    $this->issuer = $issuer;

    Http::fake(function (Request $r) use ($issuer) {
        $url = $r->url();
        if (str_ends_with($url, '/.well-known/openid-configuration')) {
            return str_starts_with($url, $issuer) ? Http::response(['issuer' => $issuer, 'authorization_endpoint' => 'https://login.microsoftonline.com/'.TENANT.'/oauth2/v2.0/authorize',
                'token_endpoint' => 'https://login.microsoftonline.com/'.TENANT.'/oauth2/v2.0/token']) : Http::response('nope', 404);
        }
        if (str_ends_with($url, '/oauth2/v2.0/token')) {
            $claims = $this->claims + ['exp' => time() + 600, 'iss' => $issuer, 'aud' => 'entra-app'];

            return Http::response(['access_token' => 'at', 'id_token' => 'e30.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.sig']);
        }

        return Http::response(['error' => 'unexpected '.$url], 500);
    });
    actAs($this->ws, $this->ws->owner);
});

afterEach(fn () => PublicHost::resolveWith(null));

function setUpEntra(array $more = []): array
{
    return api('PUT', 'group/sso', ['kind' => 'microsoft', 'tenant' => TENANT, 'client_id' => 'entra-app', 'client_secret' => 'entra-secret', 'domains' => ['ekasi.co.za'], ...$more])
        ->assertOk()->json('data');
}

/** Starts company sign-in as a visitor and comes back from Entra; returns where the browser ends up. */
function viaEntra(array $claims, string $email = 'thandi@ekasi.co.za'): string
{
    test()->flushSession();
    app('auth')->forgetGuards();
    $url = test()->withHeader('Origin', test()->origin)->postJson(test()->ws->url('auth/sso/start'), ['email' => $email])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($url)->toStartWith('https://login.microsoftonline.com/'.TENANT.'/oauth2/v2.0/authorize?')
        ->and($q['redirect_uri'])->toBe('https://'.test()->ws->host().'/api/v1/auth/sso/callback')->and($q['login_hint'])->toBe($email);
    test()->claims = $claims + ['nonce' => $q['nonce']];

    return (string) test()->withHeader('Origin', test()->origin)->get(test()->ws->url('auth/sso/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c1'])))
        ->assertRedirect()->headers->get('Location');
}

it('signs people in with Microsoft Entra ID and skips our two-step when Entra asks for it', function (): void {
    $saved = setUpEntra();
    expect($saved['redirect_uri'])->toBe('https://'.$this->ws->host().'/api/v1/auth/sso/callback')
        ->and($saved['setting'])->toMatchArray(['issuer' => $this->issuer, 'enabled' => false, 'has_secret' => true])->not->toHaveKey('client_secret');
    // Off until the owner switches it on (after a test run).
    $this->postJson($this->ws->url('auth/sso/start'), ['email' => 'thandi@ekasi.co.za'])->assertUnprocessable();
    setUpEntra(['enabled' => true]);
    $this->getJson($this->ws->url('auth/options'))->assertJsonPath('data.sso', 'Microsoft (company account)');
    $this->postJson($this->ws->url('auth/sso/check'), ['email' => 'Thandi@Ekasi.co.za'])->assertJsonPath('data.sso', true)->assertJsonPath('data.required', false);
    $this->postJson($this->ws->url('auth/sso/check'), ['email' => 'someone@gmail.com'])->assertJsonPath('data.sso', false);

    $next = viaEntra(['email' => 'Thandi@ekasi.co.za', 'name' => 'Thandi']);
    expect($next)->toStartWith('https://'.$this->ws->host().'/sign-in/continue?code=');
    parse_str((string) parse_url($next, PHP_URL_QUERY), $back);
    $this->ws->requireTwoFactor();
    $this->postJson($this->ws->url('auth/handoff'), ['code' => $back['code']])->assertOk()->assertJsonPath('status', 'signed_in');
});

it('refuses tokens from another issuer, another audience, a stale nonce, or outside the company\'s domains', function (): void {
    setUpEntra(['enabled' => true]);
    expect(viaEntra(['email' => 'thandi@ekasi.co.za', 'iss' => 'https://login.microsoftonline.com/other-tenant/v2.0']))->toContain('sign-in?sso=not-your-domain');
    expect(viaEntra(['email' => 'thandi@ekasi.co.za', 'aud' => 'someone-else']))->toContain('sign-in?sso=failed');
    expect(viaEntra(['email' => 'mallory@evil.example']))->toContain('sign-in?sso=not-your-domain');
    // Not a member and joining is off: the same answer as a wrong password would give.
    expect(viaEntra(['email' => 'new.person@ekasi.co.za'], 'new.person@ekasi.co.za'))->toContain('sign-in?sso=no-match');
    $this->get($this->ws->url('auth/sso/callback?state='.str_repeat('a', 40).'&code=c'))->assertRedirect('https://'.$this->ws->host().'/sign-in?sso=expired');
});

it('makes company sign-in the only way for its domains, but owners keep their password', function (): void {
    setUpEntra(['enabled' => true, 'required' => true]);
    $this->flushSession();
    app('auth')->forgetGuards();
    signInWeb($this->ws, 'thandi@ekasi.co.za')->assertForbidden()->assertJsonPath('title', 'Use your company sign-in');
    // A wrong password says nothing about company sign-in.
    signInWeb($this->ws, 'thandi@ekasi.co.za', 'wrong-password-123')->assertUnprocessable();
    $this->postJson($this->ws->url('auth/sso/check'), ['email' => 'thandi@ekasi.co.za'])->assertJsonPath('data.required', true);
    // The owner (even with an address in the domain) can still sign in, so nobody is locked out.
    $this->ws->owner->forceFill(['email' => 'muzi@ekasi.co.za'])->save();
    signInWeb($this->ws, 'muzi@ekasi.co.za')->assertOk();
});

it('lets new people from the company domain join with the chosen role, when switched on', function (): void {
    setUpEntra(['enabled' => true, 'join_role' => 'staff', 'join_company_id' => $this->ekasi]);
    $next = viaEntra(['email' => 'sipho@ekasi.co.za', 'name' => 'Sipho Dlamini'], 'sipho@ekasi.co.za');
    expect($next)->toContain('/sign-in/continue?code=');
    $sipho = User::query()->where('email', 'sipho@ekasi.co.za')->firstOrFail();
    expect($sipho->name)->toBe('Sipho Dlamini')->and($sipho->email_verified_at)->not->toBeNull()
        ->and($this->ws->within(fn () => Membership::query()->where('user_id', $sipho->id)->value('role')))->toBe('staff');
});

it('checks the provider before saving and lets the owner test it', function (): void {
    api('PUT', 'group/sso', ['kind' => 'microsoft', 'tenant' => 'common', 'client_id' => 'x', 'client_secret' => 'y', 'domains' => ['ekasi.co.za']])->assertUnprocessable();
    api('PUT', 'group/sso', ['kind' => 'oidc', 'issuer' => 'https://idp.internal.example', 'client_id' => 'x', 'client_secret' => 'y', 'domains' => ['ekasi.co.za']])->assertUnprocessable();
    api('PUT', 'group/sso', ['kind' => 'oidc', 'issuer' => 'http://idp.ekasi.co.za', 'client_id' => 'x', 'client_secret' => 'y', 'domains' => ['ekasi.co.za']])->assertUnprocessable();
    api('PUT', 'group/sso', ['kind' => 'microsoft', 'tenant' => TENANT, 'client_id' => 'x', 'client_secret' => 'y', 'domains' => ['gmail.com']])->assertUnprocessable();
    setUpEntra();

    $url = api('POST', 'group/sso/test')->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $this->claims = ['email' => 'muzi@ekasi.co.za', 'nonce' => $q['nonce']];
    $this->get($this->ws->url('auth/sso/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c'])))->assertRedirect('https://'.$this->ws->host().'/settings/security?sso=works');
    expect(api('GET', 'group/sso')->json('data.setting.tested_at'))->not->toBeNull();

    // Only owners and group admins manage it.
    $staff = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    actAs($this->ws, $staff);
    api('GET', 'group/sso')->assertForbidden();
    api('PUT', 'group/sso', ['kind' => 'google', 'client_id' => 'x', 'client_secret' => 'y', 'domains' => ['ekasi.co.za']])->assertForbidden();
});

it('keeps company sign-in to its own workspace', function (): void {
    setUpEntra(['enabled' => true]);
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->getJson($other->url('auth/options'))->assertJsonPath('data.sso', null);
    $this->postJson($other->url('auth/sso/check'), ['email' => 'thandi@ekasi.co.za'])->assertJsonPath('data.sso', false);
});
