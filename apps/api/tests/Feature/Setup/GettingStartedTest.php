<?php

declare(strict_types=1);

use App\Modules\Identity\Models\SocialAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountAlreadyExists;
use App\Modules\Identity\Notifications\ConfirmSignUp;
use App\Modules\Setup\Models\NudgeDue;
use App\Modules\Setup\Models\Onboarding;
use App\Modules\Setup\Notifications\GettingStartedTip;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 29B (ADR-0075): self sign-up with a free trial. "Describe your
 * business" builds the hub to check, Google sign-up is one step, and one short
 * tip a day follows what the owner hasn't done yet.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-01-04 08:00', 'Africa/Johannesburg'));
    $this->details = ['name' => 'Muzi Dlamini', 'email' => 'muzi@example.co.za', 'password' => 'a long passphrase for testing', 'company_name' => 'Ekasi iT Solutions'];
    $this->claims = [];
    Http::fake(function (Request $r) {
        $claims = $this->claims + ['exp' => time() + 600];
        $token = 'e30.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.sig';

        return str_contains($r->url(), 'token') && ($this->claims['nonce'] ?? '') !== ''
            ? Http::response(['access_token' => 'at', 'id_token' => $token, 'expires_in' => 3600])
            : Http::response(['error' => 'unexpected'], 500);
    });
});

afterEach(fn () => Carbon::setTestNow());

/** The one new workspace's sign-up row, read inside its own context (tenant tables are hidden otherwise). */
function onboardingRow(): object
{
    $group = (string) NudgeDue::query()->sole()->group_id;

    return app(TenantContextManager::class)->run(new TenantContext($group), fn () => DB::table('setup_onboarding')->sole());
}

function trialOn(): void
{
    config(['uwh.sign_up.trial' => 'on', 'uwh.sign_up.trial_days' => '14',
        'uwh.inbox.google.client_id' => 'google-client', 'uwh.inbox.google.client_secret' => 'google-secret',
        'uwh.inbox.microsoft.client_id' => 'ms-client', 'uwh.inbox.microsoft.client_secret' => 'ms-secret']);
}

/** Signs up by email, opens the link and signs in on the new address; returns its origin. */
function signUpAndSignIn(array $details): string
{
    test()->postJson(sharedUrl('sign-up'), $details)->assertStatus(202);
    $token = null;
    Notification::assertSentTo(new AnonymousNotifiable, ConfirmSignUp::class, function (ConfirmSignUp $n, array $c, AnonymousNotifiable $to) use (&$token): bool {
        parse_str((string) parse_url((string) $n->toMail($to)->actionUrl, PHP_URL_QUERY), $q);
        $token = $q['token'] ?? null;

        return true;
    });
    $made = test()->postJson(sharedUrl('sign-up/confirm'), ['token' => $token])->assertCreated();
    $origin = 'http://'.$made->json('workspace.host');
    test()->withHeader('Origin', $origin)->postJson($origin.'/api/v1/auth/handoff', ['code' => $made->json('handoff_code')])->assertOk();

    return $origin;
}

it('shows the free trial and the quick ways to sign up only when HQ has switched them on', function (): void {
    $this->getJson(sharedUrl('sign-up/options'))->assertOk()->assertJsonPath('data.trial', ['on' => false, 'days' => 0])->assertJsonPath('data.ways', ['email']);
    $this->postJson(sharedUrl('sign-up/social/google/start'), ['company_name' => 'Ekasi'])->assertUnprocessable();

    trialOn();
    $this->getJson(sharedUrl('sign-up/options'))->assertJsonPath('data.trial', ['on' => true, 'days' => 14])->assertJsonPath('data.ways', ['email', 'google', 'microsoft']);
});

it('keeps the business description from sign-up and offers the hub to check until it’s set up', function (): void {
    $origin = signUpAndSignIn($this->details + ['description' => 'We fix laptops and networks for small offices in Soweto.', 'phone' => '082 123 4567']);

    $data = $this->withHeader('Origin', $origin)->getJson($origin.'/api/v1/setup/getting-started')->assertOk()->json('data');
    expect($data)->toMatchArray(['description' => 'We fix laptops and networks for small offices in Soweto.', 'signed_up' => true, 'tips_off' => false, 'trial' => null]);

    $row = onboardingRow();
    expect($row->phone)->toBe('+27821234567')->and($row->method)->toBe('email')
        ->and(NudgeDue::query()->sole()->remind_on->toDateString())->toBe('2027-01-05');

    // Once the hub is set up, there's nothing left to check.
    $company = $this->withHeader('Origin', $origin)->getJson($origin.'/api/v1/me')->json('data.workspace.companies.0.id');
    $this->withHeader('Origin', $origin)->postJson($origin.'/api/v1/setup/apply', ['company_id' => $company, 'pack' => 'it-services', 'wording' => false, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertOk();
    $this->withHeader('Origin', $origin)->getJson($origin.'/api/v1/setup/getting-started')->assertJsonPath('data.description', null);
});

it('refuses a cell number it can’t read, and never says whether the address has an account', function (): void {
    $this->postJson(sharedUrl('sign-up'), $this->details + ['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors(['phone']);
    User::factory()->create(['email' => 'muzi@example.co.za']);
    $this->postJson(sharedUrl('sign-up'), $this->details + ['description' => 'Builders'])->assertStatus(202)->assertExactJson(['status' => 'check_email']);
    Notification::assertSentTo(new AnonymousNotifiable, AccountAlreadyExists::class);
});

it('keeps each workspace’s sign-up details to itself', function (): void {
    signUpAndSignIn($this->details + ['description' => 'IT support for clinics.']);
    $first = onboardingRow();
    $other = Workspace::create('Julocode');
    $this->origin = 'http://'.$other->host();
    $this->ws = $other;
    actAs($other, $other->owner);
    api('GET', 'setup/getting-started')->assertOk()->assertJsonPath('data.signed_up', false)->assertJsonPath('data.description', null);
    $other->within(fn () => expect(Onboarding::query()->count())->toBe(0)->and(DB::table('setup_onboarding')->count())->toBe(0));
    app(TenantContextManager::class)->run(new TenantContext($first->group_id), fn () => expect(Onboarding::query()->count())->toBe(1));
});

it('makes the workspace at once with a verified Google address, and keeps Google sign-in open for them', function (): void {
    trialOn();
    $url = $this->postJson(sharedUrl('sign-up/social/google/start'), ['company_name' => 'Ekasi iT Solutions', 'description' => 'Laptop repairs'])->assertOk()->json('data.url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($q['state'])->toStartWith('app~')->and($q['redirect_uri'])->toBe('https://app.uwh.test/api/v1/auth/social/relay');

    $this->claims = ['aud' => 'google-client', 'sub' => 'g-77', 'email' => 'Muzi@Example.co.za', 'email_verified' => true, 'name' => 'Muzi Dlamini', 'nonce' => $q['nonce']];
    $target = $this->get('http://app.uwh.test/api/v1/auth/social/relay?'.http_build_query(['state' => $q['state'], 'code' => 'c-1']))->assertRedirect()->headers->get('Location');
    expect($target)->toStartWith('https://app.uwh.test/api/v1/auth/social/sign-up/callback?');
    $next = $this->get(str_replace('https://', 'http://', (string) $target))->assertRedirect()->headers->get('Location');
    expect($next)->toStartWith('https://ekasi-it-solutions.uwh.test/sign-in/continue?code=');

    $user = User::query()->sole();
    expect($user->name)->toBe('Muzi Dlamini')->and($user->email)->toBe('muzi@example.co.za')
        ->and(SocialAccount::query()->where('user_id', $user->id)->value('subject'))->toBe('g-77')
        ->and(onboardingRow()->method)->toBe('google');
    $this->getJson('http://ekasi-it-solutions.uwh.test/api/v1/auth/options')->assertJsonPath('data.providers', ['google']);

    // The same link can't be used twice.
    $this->get(str_replace('https://', 'http://', (string) $target))->assertRedirect('https://app.uwh.test/sign-up?social=expired');
});

it('emails a confirmation first for Microsoft or an unverified address, and answers the same when the address has an account', function (): void {
    trialOn();
    $finish = function (string $provider, array $claims): string {
        $url = $this->postJson(sharedUrl("sign-up/social/{$provider}/start"), ['company_name' => 'Ekasi'])->assertOk()->json('data.url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $this->claims = $claims + ['nonce' => $q['nonce']];

        return (string) $this->get('http://app.uwh.test/api/v1/auth/social/sign-up/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c']))->headers->get('Location');
    };

    expect($finish('microsoft', ['aud' => 'ms-client', 'tid' => 't', 'oid' => 'o', 'email' => 'thabo@example.co.za', 'name' => 'Thabo']))->toBe('https://app.uwh.test/sign-up?social=check-email');
    Notification::assertSentTo(new AnonymousNotifiable, ConfirmSignUp::class);
    expect(User::query()->count())->toBe(0);

    User::factory()->create(['email' => 'lindi@example.co.za']);
    expect($finish('google', ['aud' => 'google-client', 'sub' => 'g-1', 'email' => 'lindi@example.co.za', 'email_verified' => true]))->toBe('https://app.uwh.test/sign-up?social=check-email');
    Notification::assertSentTo(new AnonymousNotifiable, AccountAlreadyExists::class);
    expect(User::query()->count())->toBe(1);
});

it('sends one tip a day about what the owner hasn’t done, the trial’s last days, then a last note and stops', function (): void {
    $ws = Workspace::create('Gatsheni Holdings');
    $this->origin = 'http://'.$ws->host();
    $this->ws = $ws;
    $ws->within(fn () => Onboarding::create(['description' => 'We build houses.', 'phone' => '+27821234567', 'method' => 'email', 'signed_up_at' => now(), 'nudges' => []]));
    NudgeDue::query()->create(['group_id' => $ws->group->id, 'remind_on' => '2027-01-05']);
    fromControlPlane('PUT', '/internal/v1/groups/'.$ws->group->id.'/entitlements', ['package' => ['key' => 'growth', 'name' => 'Growth'], 'modules' => ['desk'],
        'limits' => ['companies' => null, 'people' => null], 'status' => 'trial', 'trial_ends_on' => '2027-01-18', 'trial_days' => 14, 'offers' => []])->assertOk();
    $kinds = function () use ($ws): array {
        $k = [];
        Notification::assertSentTo($ws->owner, GettingStartedTip::class, function (GettingStartedTip $n) use (&$k): bool {
            $k[] = $n->kind.($n->step !== null ? ':'.$n->step['key'] : '');

            return true;
        });

        return $k;
    };

    $this->artisan('setup:getting-started-tips')->assertSuccessful(); // day 0: nothing due yet
    Notification::assertNothingSent();

    Carbon::setTestNow(Carbon::parse('2027-01-05 09:40', 'Africa/Johannesburg'));
    $this->artisan('setup:getting-started-tips');
    $this->artisan('setup:getting-started-tips'); // twice in a day sends once
    expect($kinds())->toBe(['hub']);

    Carbon::setTestNow(Carbon::parse('2027-01-06 09:40', 'Africa/Johannesburg'));
    $this->artisan('setup:getting-started-tips');
    expect($kinds())->toBe(['hub', 'step:setup.company.applied']);

    actAs($ws, $ws->owner);
    expect(api('GET', 'me')->json('data.trial'))->toBe(['package' => 'Growth', 'ends_on' => '2027-01-18', 'days_left' => 12]);

    Carbon::setTestNow(Carbon::parse('2027-01-15 09:40', 'Africa/Johannesburg'));
    $this->artisan('setup:getting-started-tips');
    expect($kinds())->toBe(['hub', 'step:setup.company.applied', 'days-left']);
    $mail = (new GettingStartedTip('days-left', 'gatsheni.uwh.test', 'Growth', ['done' => 1, 'total' => 4], 3))->toMail($ws->owner);
    expect($mail->subject)->toBe('3 days left in your free trial')->and(implode(' ', $mail->outroLines))->toContain('?tips=off');

    // HQ moves the workspace on when the trial ends: one last note, the cell number goes, no more tips.
    fromControlPlane('PUT', '/internal/v1/groups/'.$ws->group->id.'/entitlements', ['package' => ['key' => 'starter', 'name' => 'Starter'], 'modules' => ['desk'],
        'limits' => ['companies' => null, 'people' => null], 'status' => 'active', 'trial_ends_on' => null, 'trial_days' => 14, 'offers' => []])->assertOk();
    Carbon::setTestNow(Carbon::parse('2027-01-19 09:40', 'Africa/Johannesburg'));
    $this->artisan('setup:getting-started-tips');
    expect($kinds())->toBe(['hub', 'step:setup.company.applied', 'days-left', 'ended'])
        ->and(NudgeDue::query()->count())->toBe(0)
        ->and($ws->within(fn () => DB::table('setup_onboarding')->sole()->phone))->toBeNull();
});

it('stops the tips when the owner says so; staff can’t', function (): void {
    $ws = Workspace::create('Gatsheni Holdings');
    $this->origin = 'http://'.$ws->host();
    $this->ws = $ws;
    $ws->within(fn () => Onboarding::create(['description' => null, 'method' => 'email', 'signed_up_at' => now(), 'nudges' => []]));
    NudgeDue::query()->create(['group_id' => $ws->group->id, 'remind_on' => '2027-01-05']);

    actAs($ws, $ws->addMember('staff', 'Gatsheni Holdings'));
    api('POST', 'setup/getting-started/tips-off')->assertForbidden();
    actAs($ws, $ws->owner);
    api('POST', 'setup/getting-started/tips-off')->assertOk();
    expect(NudgeDue::query()->count())->toBe(0)->and(api('GET', 'setup/getting-started')->json('data.tips_off'))->toBeTrue();
});
