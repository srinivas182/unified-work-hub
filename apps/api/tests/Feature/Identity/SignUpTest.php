<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\SignUpRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountAlreadyExists;
use App\Modules\Identity\Notifications\ConfirmSignUp;
use App\Modules\Organisation\Events\GroupCreated;
use App\Modules\Organisation\Models\Group;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->details = [
        'name' => 'Muzi Dlamini',
        'email' => 'Muzi@Example.co.za',
        'password' => 'a long passphrase for testing',
        'company_name' => 'Ekasi iT Solutions',
    ];
});

/** Signs up and returns the link token and code from the email. */
function signUp(array $details): array
{
    test()->postJson(sharedUrl('sign-up'), $details)->assertStatus(202)->assertExactJson(['status' => 'check_email']);

    $sent = null;
    Notification::assertSentTo(new AnonymousNotifiable, ConfirmSignUp::class, function (ConfirmSignUp $n, array $channels, AnonymousNotifiable $to) use (&$sent): bool {
        $mail = $n->toMail($to);
        parse_str((string) parse_url((string) $mail->actionUrl, PHP_URL_QUERY), $query);
        preg_match('/\*\*(\d{6})\*\*/', implode(' ', array_merge($mail->introLines, $mail->outroLines)), $m);
        $sent = ['token' => $query['token'] ?? null, 'code' => $m[1] ?? null, 'to' => $to->routes['mail']];

        return true;
    });

    return $sent;
}

it('creates nothing until the email address is confirmed', function (): void {
    $sent = signUp($this->details);

    expect($sent['to'])->toBe('muzi@example.co.za')
        ->and(User::query()->count())->toBe(0)
        ->and(SignUpRequest::query()->count())->toBe(1);
});

it('creates the workspace, account and owner role when the link is opened', function (): void {
    Event::fake([GroupCreated::class]);
    $sent = signUp($this->details);

    $response = $this->postJson(sharedUrl('sign-up/confirm'), ['token' => $sent['token']])
        ->assertCreated()
        ->assertJsonPath('workspace.name', 'Ekasi iT Solutions')
        ->assertJsonPath('workspace.host', 'ekasi-it-solutions.uwh.test');

    expect($response->json('handoff_code'))->toBeString();

    $user = User::query()->sole();
    expect($user->email)->toBe('muzi@example.co.za')
        ->and($user->email_verified_at)->not->toBeNull();

    Event::assertDispatched(GroupCreated::class, fn (GroupCreated $e): bool => $e->slug === 'ekasi-it-solutions');

    // The handoff code signs them in on their new address, once.
    $host = 'http://ekasi-it-solutions.uwh.test';
    $this->withHeader('Origin', $host)->postJson($host.'/api/v1/auth/handoff', ['code' => $response->json('handoff_code')])
        ->assertOk()->assertJsonPath('status', 'signed_in');
    $this->withHeader('Origin', $host)->getJson($host.'/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.memberships.0.role', Membership::ROLE_GROUP_OWNER)
        ->assertJsonPath('data.workspace.companies.0.name', 'Ekasi iT Solutions');
});

it('confirms with the 6-digit code on mobile and returns tokens', function (): void {
    $sent = signUp($this->details);

    $this->postJson(sharedUrl('sign-up/confirm'), [
        'email' => 'muzi@example.co.za', 'code' => $sent['code'], 'client' => 'mobile', 'device_name' => 'Muzi’s phone',
    ])->assertCreated()->assertJsonStructure(['tokens' => ['access_token', 'refresh_token', 'expires_in']]);
});

it('ends the request after five wrong codes', function (): void {
    $sent = signUp($this->details);
    $wrong = $sent['code'] === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $_) {
        $this->postJson(sharedUrl('sign-up/confirm'), ['email' => 'muzi@example.co.za', 'code' => $wrong])->assertStatus(422);
    }

    $this->postJson(sharedUrl('sign-up/confirm'), ['email' => 'muzi@example.co.za', 'code' => $sent['code']])
        ->assertStatus(422)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/sign-up-confirmation-failed');
});

it('works only once per link', function (): void {
    $sent = signUp($this->details);

    $this->postJson(sharedUrl('sign-up/confirm'), ['token' => $sent['token']])->assertCreated();
    $this->postJson(sharedUrl('sign-up/confirm'), ['token' => $sent['token']])->assertStatus(422);

    expect(User::query()->count())->toBe(1);
});

it('does not reveal that an email address already has an account', function (): void {
    $workspace = Workspace::create();
    $email = (string) $workspace->owner->email;

    $this->postJson(sharedUrl('sign-up'), [...$this->details, 'email' => strtoupper($email)])
        ->assertStatus(202)->assertExactJson(['status' => 'check_email']);

    Notification::assertSentTo(new AnonymousNotifiable, AccountAlreadyExists::class);
    Notification::assertNotSentTo(new AnonymousNotifiable, ConfirmSignUp::class);
});

it('rejects passwords found in data breaches', function (): void {
    $this->postJson(sharedUrl('sign-up'), [...$this->details, 'password' => BREACHED_PASSWORD])
        ->assertUnprocessable()->assertJsonStructure(['errors' => ['password']]);
});

it('is only offered on the shared address', function (): void {
    $workspace = Workspace::create();

    $this->postJson($workspace->url('sign-up'), $this->details)->assertNotFound();
});

it('gives each workspace a unique web address', function (): void {
    Workspace::create('Ekasi iT Solutions');
    $sent = signUp([...$this->details, 'email' => 'someone@else.co.za']);

    $this->postJson(sharedUrl('sign-up/confirm'), ['token' => $sent['token']])
        ->assertCreated()->assertJsonPath('workspace.host', 'ekasi-it-solutions-2.uwh.test');
});

it('keeps a partner’s referral code with the new workspace and tells the control plane (Sprint 46A)', function (): void {
    Http::fake(['*' => Http::response(['status' => 'synced'])]);
    $sent = signUp([...$this->details, 'ref' => 'ekasi-ab12c']);
    $this->postJson(sharedUrl('sign-up/confirm'), ['token' => $sent['token']])->assertCreated();

    $sync = Http::recorded(fn (HttpRequest $r): bool => preg_match('#/directory/groups/[0-9a-f-]{36}$#', $r->url()) === 1)->first();
    expect($sync)->not->toBeNull()->and($sync[0]['referral_code'])->toBe('EKASI-AB12C');
    $groupId = basename($sync[0]->url());
    expect(app(TenantContextManager::class)->run(new TenantContext($groupId), fn () => Group::query()->value('referral_code')))->toBe('EKASI-AB12C');
    // Something that isn't a code is ignored, not an error.
    test()->postJson(sharedUrl('sign-up'), [...$this->details, 'email' => 'other@example.co.za', 'ref' => '<script>'])->assertUnprocessable();
});

/* Sprint 52 (ADR-0145): before the doors open, or while HQ has closed them, everyone gets the same answer. */
it('answers everyone the same way while sign-ups are on the waitlist', function (): void {
    config(['uwh.sign_up.mode' => 'waitlist']);
    $existing = Workspace::create('Gatsheni Holdings');
    $answer = fn (array $details) => $this->postJson(sharedUrl('sign-up'), $details)->assertStatus(409)->json();
    $new = $answer($this->details);
    $taken = $answer([...$this->details, 'email' => (string) $existing->owner->email]);
    expect($new)->toBe($taken)->and($new['detail'])->toContain('not taking new sign-ups just yet');
    Notification::assertNothingSent();
});

it('gives testers the link on a test server when the address is made-up, and never otherwise (ADR-0166)', function (): void {
    config(['uwh.identity.test_two_factor_code' => '123456']);
    $link = $this->postJson(sharedUrl('sign-up'), [...$this->details, 'email' => 'muzi.tester@example.invalid'])->assertStatus(202)->json('test_link');
    expect($link)->toContain('/sign-up/confirm?token=');
    $this->postJson(sharedUrl('sign-up'), [...$this->details, 'email' => 'real.person@mayuraconsultancy.com'])->assertStatus(202)->assertExactJson(['status' => 'check_email']);

    config(['uwh.identity.test_two_factor_code' => '']);
    $this->postJson(sharedUrl('sign-up'), [...$this->details, 'email' => 'other.tester@example.invalid'])->assertStatus(202)->assertExactJson(['status' => 'check_email']);
});
