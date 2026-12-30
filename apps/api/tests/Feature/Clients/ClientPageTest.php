<?php

declare(strict_types=1);

require_once __DIR__.'/../Inbox/helpers.php';

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloStaff = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->admin);
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'emails' => ['thandi@client.co.za'], 'phones' => [], 'home_company_id' => $this->ekasi])->assertCreated()->json('data');
});

it('shows a client’s emails, jobs, notes and calls on one timeline, newest first', function (): void {
    $box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Support'])->json('data');
    fromEdge($box['address'], mimeEmail(['id' => 'c1@client.co.za', 'subject' => 'Printer offline']))->assertStatus(202);

    actAs($this->ws, $this->tech);
    $conversation = api('GET', 'inbox/conversations')->json('data.0.id');
    // An email that becomes a job is linked to the client by its sender.
    $fromEmail = api('POST', "inbox/conversations/{$conversation}/job")->assertCreated()->json('data');
    $manual = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Install Wi-Fi in the waiting room', 'client_id' => $this->client['id']])->assertCreated()->json('data');
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Nope', 'client_id' => (string) Str::uuid7()])->assertUnprocessable()->assertJsonValidationErrors(['client_id']);
    api('POST', "clients/{$this->client['id']}/activities", ['kind' => 'call', 'body' => 'Called Thandi about the printer. Coming Thursday.'])->assertCreated();
    api('POST', "clients/{$this->client['id']}/activities", ['kind' => 'shout', 'body' => 'x'])->assertUnprocessable();

    $page = api('GET', "clients/{$this->client['id']}")->assertOk()->json('data');
    $kinds = collect($page['timeline'])->pluck('kind')->all();
    expect($kinds)->toContain('email', 'job', 'call')
        ->and(collect($page['timeline'])->where('kind', 'job')->pluck('id')->sort()->values()->all())->toBe(collect([$fromEmail['id'], $manual['id']])->sort()->values()->all())
        ->and($page['stats'])->toMatchArray(['open_jobs' => 2, 'jobs' => 2, 'open_conversations' => 1])
        ->and($page['stats']['last_contact_at'])->not->toBeNull()
        ->and(collect($page['timeline'])->firstWhere('kind', 'call')['title'])->toBe($this->tech->name.' called')
        ->and($page['can_manage'])->toBeFalse();
    expect(api('GET', 'clients')->json('data.0.last_contact_at'))->not->toBeNull();
});

it('keeps the people at a client, with one main contact, changed only by people who manage the client', function (): void {
    $id = $this->client['id'];
    $a = api('POST', "clients/{$id}/contacts", ['name' => 'Thandi Mokoena', 'role' => 'Practice manager', 'email' => 'Thandi@Client.co.za', 'phone' => '082 555 0101', 'is_primary' => true])->assertCreated()->json('data');
    expect($a)->toMatchArray(['email' => 'thandi@client.co.za', 'phone' => '+27825550101', 'is_primary' => true]);
    api('POST', "clients/{$id}/contacts", ['name' => 'Dr Sipho Ndlovu', 'is_primary' => true])->assertCreated();
    $contacts = api('GET', "clients/{$id}")->json('data.contacts');
    expect(collect($contacts)->where('is_primary', true)->pluck('name')->all())->toBe(['Dr Sipho Ndlovu']);

    actAs($this->ws, $this->tech);
    api('POST', "clients/{$id}/contacts", ['name' => 'Someone'])->assertForbidden();
    api('DELETE', "clients/{$id}/contacts/{$a['id']}")->assertForbidden();
});

it('lets only the writer remove a note', function (): void {
    $note = api('POST', "clients/{$this->client['id']}/activities", ['kind' => 'note', 'body' => 'Prefers WhatsApp.'])->json('data');
    actAs($this->ws, $this->tech);
    api('DELETE', "clients/{$this->client['id']}/activities/{$note['id']}")->assertForbidden();
    actAs($this->ws, $this->admin);
    api('DELETE', "clients/{$this->client['id']}/activities/{$note['id']}")->assertNoContent();
});

it('shares a client with the whole group, or only with the companies that serve them', function (): void {
    actAs($this->ws, $this->juloStaff);
    api('GET', "clients/{$this->client['id']}")->assertOk();

    actAs($this->ws, $this->admin);
    api('PUT', "clients/{$this->client['id']}", ['name' => 'Orlando Clinic', 'emails' => ['thandi@client.co.za'], 'home_company_id' => $this->ekasi, 'shared' => false])
        ->assertOk()->assertJsonPath('data.shared', false);

    actAs($this->ws, $this->juloStaff);
    api('GET', "clients/{$this->client['id']}")->assertNotFound();
    expect(api('GET', 'clients')->json('data'))->toBe([]);
    actAs($this->ws, $this->tech);
    api('GET', "clients/{$this->client['id']}")->assertOk();
    actAs($this->ws, $this->ws->owner);
    api('GET', "clients/{$this->client['id']}")->assertOk();
});

it('keeps a client’s page inside its workspace', function (): void {
    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("clients/{$this->client['id']}"))->assertNotFound();
    $this->withHeader('Origin', 'http://'.$other->host())->postJson($other->url("clients/{$this->client['id']}/activities"), ['kind' => 'note', 'body' => 'hello'])->assertNotFound();
});

it('says plainly which email address or cell number is wrong (tester observation)', function (): void {
    $errors = api('POST', 'clients', ['name' => 'Maza Williams', 'emails' => ['maza.williams@test'], 'phones' => ['082 123 4567', '08456712']])
        ->assertStatus(422)->json('errors');
    expect($errors)->toMatchArray([
        'emails.0' => ['“maza.williams@test” isn’t an email address. Use one like name@company.co.za.'],
        'phones.1' => ['“08456712” isn’t a cell number. Use one like 082 123 4567 or +27 82 123 4567.'],
    ]);
    expect(api('POST', 'clients', ['name' => ''])->assertStatus(422)->json('errors.name'))->toBe(['Fill in the client’s name.']);
});
