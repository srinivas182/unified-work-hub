<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\Membership;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
});

function linkToken(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return (string) $query['token'];
}

function newLink(array $data = []): string
{
    $response = test()->withHeader('Origin', test()->origin)->postJson(test()->ws->url('invite-links'),
        [...['company_id' => test()->ekasi, 'role' => 'staff'], ...$data])->assertCreated();

    return linkToken($response->json('url'));
}

it('lets people ask to join with a link, and an admin approves them', function (): void {
    actAs($this->ws, $this->ws->owner);
    $token = newLink(['allowed_domain' => 'ekasi.co.za', 'max_uses' => 5]);
    $this->flushSession();

    $this->getJson($this->ws->url("invite-links/open/{$token}"))->assertOk()
        ->assertJsonPath('data.company', 'Ekasi iT Solutions')->assertJsonPath('data.role_name', 'Staff');
    $this->postJson($this->ws->url("invite-links/open/{$token}/join"), ['name' => 'Sipho', 'email' => 'sipho@gmail.com', 'password' => 'a-long-safe-password'])
        ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Use your @ekasi.co.za email address.');
    $this->postJson($this->ws->url("invite-links/open/{$token}/join"), ['name' => 'Sipho', 'email' => 'Sipho@Ekasi.co.za', 'password' => 'a-long-safe-password'])
        ->assertCreated()->assertJsonPath('status', 'waiting_for_approval');

    signInWeb($this->ws, 'sipho@ekasi.co.za', 'a-long-safe-password')->assertForbidden()->assertJsonPath('detail', fn (string $d) => str_contains($d, 'approve'));

    actAs($this->ws, $this->ws->owner);
    $pending = collect($this->withHeader('Origin', $this->origin)->getJson($this->ws->url('people?status=pending'))->json('data'))->first();
    expect($pending['name'])->toBe('Sipho')->and($pending['status'])->toBe('pending');
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url("people/{$pending['id']}/approve"))->assertOk()->assertJsonPath('data.status', 'active');

    $this->flushSession();
    signInWeb($this->ws, 'sipho@ekasi.co.za', 'a-long-safe-password')->assertOk();
});

it('stops working when used up, expired or turned off', function (): void {
    actAs($this->ws, $this->ws->owner);
    $once = newLink(['max_uses' => 1]);
    $this->postJson($this->ws->url("invite-links/open/{$once}/join"), ['name' => 'A', 'email' => 'a@example.com', 'password' => 'a-long-safe-password'])->assertCreated();
    $this->postJson($this->ws->url("invite-links/open/{$once}/join"), ['name' => 'B', 'email' => 'b@example.com', 'password' => 'a-long-safe-password'])->assertNotFound();

    $short = newLink(['expires_in_days' => 1]);
    $this->travel(2)->days();
    $this->getJson($this->ws->url("invite-links/open/{$short}"))->assertNotFound();
    $this->travelBack();

    $created = $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invite-links'), ['company_id' => $this->ekasi, 'role' => 'staff'])->assertCreated();
    [$off, $id] = [linkToken($created->json('url')), $created->json('data.id')];
    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url("invite-links/{$id}"))->assertOk();
    $this->getJson($this->ws->url("invite-links/open/{$off}"))->assertNotFound();
});

it('gives only company roles, within the creator’s access', function (): void {
    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invite-links'), ['company_id' => $this->ekasi, 'role' => 'group_admin'])->assertUnprocessable();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invite-links'), ['company_id' => $this->ekasi, 'role' => 'guest_client'])->assertUnprocessable();

    actAs($this->ws, $this->ws->addMember('supervisor', 'Ekasi iT Solutions'));
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invite-links'), ['company_id' => $this->ekasi, 'role' => 'company_admin'])->assertForbidden();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invite-links'), ['company_id' => $this->ws->companyId('Julocode'), 'role' => 'staff'])->assertForbidden();
});

it('only works in its own workspace', function (): void {
    actAs($this->ws, $this->ws->owner);
    $token = newLink();
    $other = Workspace::create('Other Group');

    $this->getJson($other->url("invite-links/open/{$token}"))->assertNotFound();
    $this->postJson($other->url("invite-links/open/{$token}/join"), ['name' => 'X', 'email' => 'x@example.com', 'password' => 'a-long-safe-password'])->assertNotFound();
});

it('invites many people at once, row by row', function (): void {
    actAs($this->ws, $this->ws->owner);
    $existing = UserFactory::new()->create();

    $response = $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invitations/bulk'), [
        'company_id' => $this->ekasi, 'role' => 'staff',
        'people' => ['one@example.com', '082 123 4567', 'not an address', 'ONE@example.com', (string) $existing->email],
    ])->assertOk();

    expect($response->json('invited'))->toBe(3)->and($response->json('failed'))->toBe(2)
        ->and($response->json('data.1.whatsapp_url'))->toStartWith('https://wa.me/27821234567')
        ->and($response->json('data.2.error'))->toBe('Not an email address or cell number.')
        ->and($response->json('data.3.error'))->toBe('Listed twice.');
    expect($this->ws->within(fn () => Membership::query()->count()))->toBe(1); // nobody joined yet
});

it('refuses bulk invites without permission', function (): void {
    actAs($this->ws, $this->ws->addMember('staff', 'Ekasi iT Solutions'));
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invitations/bulk'),
        ['company_id' => $this->ekasi, 'role' => 'staff', 'people' => ['a@example.com']])->assertForbidden();
});
