<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Notifications\ConfirmEmailToJoin;
use App\Modules\Identity\Notifications\InvitationToJoin;
use App\Modules\Identity\Notifications\JoinRequestWaiting;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Notifications\JobAssignedToYou;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
});

function joinLink(array $data = []): string
{
    $url = api('POST', 'invite-links', [...['company_id' => test()->ekasi, 'role' => 'staff'], ...$data])->assertCreated()->json('url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    return (string) $q['token'];
}

function askToJoin(string $token, string $email): TestResponse
{
    test()->flushSession();
    app('auth')->forgetGuards();

    return test()->postJson(test()->ws->url("invite-links/open/{$token}/join"), ['name' => 'Sipho Dlamini', 'email' => $email, 'password' => 'a-long-safe-password']);
}

it('tells the people who can approve when someone asks to join', function (): void {
    actAs($this->ws, $this->admin);
    $token = joinLink();
    askToJoin($token, 'sipho@example.com')->assertCreated()->assertJsonPath('status', 'waiting_for_approval');

    Notification::assertSentTo([$this->admin, $this->ws->owner], JoinRequestWaiting::class, function (JoinRequestWaiting $n): bool {
        $mail = $n->toMail(new AnonymousNotifiable);

        return $n->personName === 'Sipho Dlamini' && $n->companyName === 'Ekasi iT Solutions'
            && $mail->viewData['brand']['name'] === 'Ekasi iT Solutions' && str_ends_with($n->url, '/settings/people');
    });
    Notification::assertNotSentTo([$this->staff, $this->juloAdmin], JoinRequestWaiting::class);
});

it('lets people in once they confirm a company email, with an auto-approving link', function (): void {
    actAs($this->ws, $this->admin);
    $token = joinLink(['allowed_domain' => 'ekasi.co.za', 'auto_approve' => true]);
    $this->getJson($this->ws->url("invite-links/open/{$token}"))->assertJsonPath('data.needs_approval', false);

    askToJoin($token, 'sipho@ekasi.co.za')->assertCreated()->assertJsonPath('status', 'confirm_email');
    Notification::assertNothingSentTo($this->admin);
    $confirmUrl = null;
    Notification::assertSentOnDemand(ConfirmEmailToJoin::class, function (ConfirmEmailToJoin $n, array $channels, AnonymousNotifiable $to) use (&$confirmUrl): bool {
        $confirmUrl = $n->url;

        return $to->routes['mail'] === 'sipho@ekasi.co.za';
    });
    parse_str((string) parse_url((string) $confirmUrl, PHP_URL_QUERY), $q);
    expect($confirmUrl)->toContain('/join/confirm?token=');

    $this->postJson($this->ws->url('invite-links/confirm-email'), ['token' => $q['token']])->assertOk()->assertJsonPath('status', 'joined');
    $this->postJson($this->ws->url('invite-links/confirm-email'), ['token' => $q['token']])->assertNotFound();

    $membership = $this->ws->within(fn () => Membership::query()->whereHas('user', fn ($u) => $u->where('email', 'sipho@ekasi.co.za'))->first());
    expect($membership->status)->toBe(Membership::STATUS_ACTIVE);
    signInWeb($this->ws, 'sipho@ekasi.co.za', 'a-long-safe-password')->assertOk();
});

it('lets someone with an already-confirmed company email straight in', function (): void {
    $sipho = UserFactory::new()->create(['email' => 'sipho@ekasi.co.za', 'email_verified_at' => now()]);
    $this->ws->addMember('staff', 'Julocode', $sipho);
    actAs($this->ws, $this->admin);
    $token = joinLink(['allowed_domain' => 'ekasi.co.za', 'auto_approve' => true]);

    actAs($this->ws, $sipho);
    api('POST', "invite-links/open/{$token}/join-as-me")->assertOk()->assertJsonPath('status', 'joined');
});

it('never auto-approves public email domains, or links without a domain', function (): void {
    actAs($this->ws, $this->admin);
    api('POST', 'invite-links', ['company_id' => $this->ekasi, 'role' => 'staff', 'allowed_domain' => 'gmail.com', 'auto_approve' => true])
        ->assertUnprocessable()->assertJsonPath('errors.auto_approve.0', 'Use your company’s own email domain to let people in without approval.');
    api('POST', 'invite-links', ['company_id' => $this->ekasi, 'role' => 'staff', 'auto_approve' => true])->assertUnprocessable();
});

it('falls back to an admin when the link was turned off before the email was confirmed', function (): void {
    actAs($this->ws, $this->admin);
    $created = api('POST', 'invite-links', ['company_id' => $this->ekasi, 'role' => 'staff', 'allowed_domain' => 'ekasi.co.za', 'auto_approve' => true])->json();
    parse_str((string) parse_url($created['url'], PHP_URL_QUERY), $q);
    askToJoin($q['token'], 'thabo@ekasi.co.za')->assertJsonPath('status', 'confirm_email');
    $confirm = null;
    Notification::assertSentOnDemand(ConfirmEmailToJoin::class, function (ConfirmEmailToJoin $n) use (&$confirm): bool {
        parse_str((string) parse_url($n->url, PHP_URL_QUERY), $c);
        $confirm = $c['token'];

        return true;
    });

    actAs($this->ws, $this->admin);
    api('DELETE', "invite-links/{$created['data']['id']}")->assertOk();
    $this->flushSession();
    $this->postJson($this->ws->url('invite-links/confirm-email'), ['token' => $confirm])->assertOk()->assertJsonPath('status', 'waiting_for_approval');
    Notification::assertSentTo($this->admin, JoinRequestWaiting::class);
});

it('puts the company name and logo on emails', function (): void {
    actAs($this->ws, $this->admin);
    actAs($this->ws, $this->ws->owner);
    api('PUT', "companies/{$this->ekasi}/branding", ['brand_color' => '#0A7C4A', 'wording' => []])->assertOk();
    $notification = (new JobAssignedToYou('EKA-1', 'Printer', 'Thandi', 'https://x.test/jobs/1', null))
        ->withBrand($this->ws->within(fn () => app(Organisations::class)->mailBrand($this->ekasi)));
    $html = (string) $notification->toMail(new AnonymousNotifiable)->render();
    expect($html)->toContain('Ekasi iT Solutions')->toContain('#0A7C4A')->toContain('Sent with')
        ->and(MailBrandText())->toBeTrue();
});

function MailBrandText(): bool
{
    $html = (string) (new InvitationToJoin('A', 'B', 'https://x.test'))->toMail(new AnonymousNotifiable)->render();

    return str_contains($html, config('app.name')) && ! str_contains($html, 'Sent with');
}
