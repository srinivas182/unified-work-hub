<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Notifications\InvitationToJoin;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
});

function invite(array $data): TestResponse
{
    $ws = test()->ws;

    return test()->withHeader('Origin', 'http://'.$ws->host())->postJson($ws->url('invitations'), $data);
}

function tokenFrom(string $link): string
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    return (string) $query['token'];
}

it('invites by email and the new person joins with their own password', function (): void {
    $response = invite(['company_id' => $this->ws->companyId('Ekasi iT Solutions'), 'email' => 'Thandi@Example.com', 'role' => 'staff'])
        ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('whatsapp_url', null);

    Notification::assertSentTo(new AnonymousNotifiable, InvitationToJoin::class,
        fn ($n, $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'thandi@example.com');

    $token = tokenFrom($response->json('link'));
    $this->postJson($this->ws->url('auth/sign-out'));
    $this->app['auth']->forgetGuards();

    $this->getJson($this->ws->url("invitations/open/{$token}"))
        ->assertOk()->assertJsonPath('data.company', 'Ekasi iT Solutions')->assertJsonPath('data.invited_by', $this->ws->owner->name);

    $this->postJson($this->ws->url("invitations/open/{$token}/accept"), ['name' => 'Thandi M', 'password' => 'another long passphrase'])
        ->assertCreated()->assertJsonPath('data.email', 'thandi@example.com')->assertJsonPath('data.email_verified', true);

    signInWeb($this->ws, 'thandi@example.com', 'another long passphrase')->assertOk();
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))
        ->assertJsonPath('data.memberships.0.role', 'staff')
        ->assertJsonPath('data.memberships.0.company_id', $this->ws->companyId('Ekasi iT Solutions'));

    // The link works once.
    $this->getJson($this->ws->url("invitations/open/{$token}"))->assertNotFound();
});

it('invites by cell number with a one-tap WhatsApp link', function (): void {
    $response = invite(['company_id' => $this->ws->companyId('Julocode'), 'phone' => '082 555 1234', 'role' => 'staff'])->assertCreated();

    expect($response->json('data.phone'))->toBe('+27825551234')
        ->and($response->json('whatsapp_url'))->toStartWith('https://wa.me/27825551234?text=');
    Notification::assertNothingSent();

    $token = tokenFrom($response->json('link'));
    $this->getJson($this->ws->url("invitations/open/{$token}"))->assertJsonPath('data.phone', '+2782••••234');

    $this->postJson($this->ws->url("invitations/open/{$token}/accept"), ['name' => 'Sipho', 'password' => 'another long passphrase'])->assertCreated();
    $this->app['auth']->forgetGuards();
    signInWeb($this->ws, '0825551234', 'another long passphrase')->assertOk();
});

it('lets someone who already has an account accept while signed in', function (): void {
    $existing = UserFactory::new()->create(['email' => 'lindiwe@example.com']);
    $token = tokenFrom(invite(['company_id' => $this->ws->companyId('Julocode'), 'email' => 'lindiwe@example.com', 'role' => 'company_admin'])->json('link'));

    $this->postJson($this->ws->url("invitations/open/{$token}/accept"), ['name' => 'X', 'password' => 'another long passphrase'])
        ->assertStatus(409)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/account-exists');

    // As someone else: refused.
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url("invitations/open/{$token}/accept-as-me"))->assertForbidden();

    $this->postJson($this->ws->url('auth/sign-out'));
    $this->app['auth']->forgetGuards();
    $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions', $existing);
    signInWeb($this->ws, 'lindiwe@example.com')->assertOk();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url("invitations/open/{$token}/accept-as-me"))->assertOk();
});

it('lets only owners and admins invite, and only to their companies', function (): void {
    $this->postJson($this->ws->url('auth/sign-out'));
    $this->app['auth']->forgetGuards();

    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    signInWeb($this->ws, (string) $staff->email);
    invite(['company_id' => $this->ws->companyId('Ekasi iT Solutions'), 'email' => 'a@example.com', 'role' => 'staff'])->assertForbidden();

    $this->postJson($this->ws->url('auth/sign-out'));
    $this->app['auth']->forgetGuards();
    $admin = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    signInWeb($this->ws, (string) $admin->email);

    invite(['company_id' => $this->ws->companyId('Julocode'), 'email' => 'a@example.com', 'role' => 'staff'])
        ->assertUnprocessable()->assertJsonStructure(['errors' => ['company_id']]);
    invite(['company_id' => $this->ws->companyId('Ekasi iT Solutions'), 'email' => 'a@example.com', 'role' => 'group_admin'])->assertForbidden();
    invite(['company_id' => $this->ws->companyId('Ekasi iT Solutions'), 'email' => 'a@example.com', 'role' => 'staff'])->assertCreated();
});

it('validates the invitation details', function (array $data, string $field): void {
    invite(['company_id' => $this->ws->companyId('Julocode'), 'role' => 'staff', ...$data])
        ->assertUnprocessable()->assertJsonStructure(['errors' => [$field]]);
})->with([
    'neither email nor phone' => [[], 'email'],
    'both email and phone' => [['email' => 'a@example.com', 'phone' => '0821234567'], 'email'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'owner role' => [['email' => 'a@example.com', 'role' => 'group_owner'], 'role'],
]);

it('cancels an invitation', function (): void {
    $response = invite(['company_id' => $this->ws->companyId('Julocode'), 'email' => 'a@example.com', 'role' => 'staff']);

    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url('invitations/'.$response->json('data.id')))->assertOk();
    $this->getJson($this->ws->url('invitations/open/'.tokenFrom($response->json('link'))))->assertNotFound();
});

it('replaces an open invitation for the same person', function (): void {
    $first = invite(['company_id' => $this->ws->companyId('Julocode'), 'email' => 'a@example.com', 'role' => 'staff']);
    invite(['company_id' => $this->ws->companyId('Julocode'), 'email' => 'a@example.com', 'role' => 'company_admin'])->assertCreated();

    $this->getJson($this->ws->url('invitations/open/'.tokenFrom($first->json('link'))))->assertNotFound();
});
