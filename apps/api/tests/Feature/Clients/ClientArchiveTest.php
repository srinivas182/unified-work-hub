<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Clients\Models\Client;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * "Remove client" archives instead of deleting: history stays, the client
 * leaves the lists and can be brought back. It's refused while invoices are
 * unpaid or jobs are open, across the whole workspace.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('group_admin');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    $this->viewer = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', 'billing/settings', ['company_id' => $this->ekasi, 'vat_registered' => false, 'invoice_prefix' => 'EKA-INV', 'credit_prefix' => 'EKA-CN', 'invoice_due_days' => 14,
        'invoice_terms' => 'Payment within 14 days.', 'bank_details' => 'FNB 62000000000'])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Orlando Clinic', 'emails' => ['admin@orlando.test'], 'home_company_id' => $this->ekasi, 'company_ids' => [$this->julo], 'shared' => true])
        ->assertCreated()->json('data');
    $this->activity = api('POST', "clients/{$this->client['id']}/activities", ['kind' => 'note', 'body' => 'Met the practice manager.'])->assertCreated()->json('data');
});

it('archives a client instead of deleting it, keeps the history, hides it from lists, and brings it back', function (): void {
    $id = $this->client['id'];
    api('DELETE', "clients/{$id}")->assertNoContent();
    api('DELETE', "clients/{$id}")->assertNoContent(); // pressed twice: still archived once
    expect($this->ws->within(fn () => Client::query()->find($id)))->not->toBeNull()
        ->and($this->ws->within(fn () => AuditEvent::query()->where('action', 'clients.client.archived')->count()))->toBe(1);
    expect(collect(api('GET', 'clients')->assertOk()->json('data'))->pluck('id'))->not->toContain($id);
    $archived = api('GET', 'clients?archived=1')->assertOk()->json('data');
    expect(collect($archived)->pluck('id')->all())->toBe([$id])->and($archived[0]['archived_at'])->not->toBeNull();
    // The client's page and timeline are still there.
    api('GET', "clients/{$id}")->assertOk();
    // Their email is still theirs: a new client with it is told to bring the old one back.
    api('POST', 'clients', ['name' => 'Orlando Clinic (new)', 'emails' => ['admin@orlando.test']])->assertUnprocessable()
        ->assertJsonPath('detail', 'admin@orlando.test is already on Orlando Clinic. Orlando Clinic is archived: restore it from Archived clients.');

    api('POST', "clients/{$id}/restore")->assertOk()->assertJsonPath('data.archived_at', null);
    expect(collect(api('GET', 'clients')->json('data'))->pluck('id'))->toContain($id)
        ->and($this->ws->within(fn () => AuditEvent::query()->where('action', 'clients.client.restored')->count()))->toBe(1);
});

it('refuses while invoices are unpaid or jobs are open, in any company, and says what to finish', function (): void {
    $id = $this->client['id'];
    $invoice = api('POST', 'billing/invoices', ['company_id' => $this->ekasi, 'client_id' => $id])->assertCreated()->json('data');
    api('PUT', "billing/invoices/{$invoice['id']}", ['bill_to' => ['name' => 'Orlando Clinic', 'address' => '1 Mahalefele Road'],
        'lines' => [['kind' => 'item', 'description' => 'Access points', 'quantity_milli' => 1000, 'unit_price_minor' => 100000]]])->assertOk();
    api('POST', "billing/invoices/{$invoice['id']}/issue")->assertOk();
    // A job at Julocode, made by Julocode's admin.
    actAs($this->ws, $this->juloAdmin);
    $job = api('POST', 'jobs', ['company_id' => $this->julo, 'title' => 'Fix the printer', 'client_id' => $id])->assertCreated()->json('data');

    actAs($this->ws, $this->admin);
    api('DELETE', "clients/{$id}")->assertStatus(409)
        ->assertJsonPath('detail', 'Orlando Clinic still has 1 unpaid invoice and 1 open job. Finish or close them first, then remove the client.');

    api('POST', "billing/invoices/{$invoice['id']}/payments", ['amount_minor' => 100000, 'method' => 'eft', 'received_on' => '2027-01-04'])->assertCreated();
    api('DELETE', "clients/{$id}")->assertStatus(409)->assertJsonPath('detail', 'Orlando Clinic still has 1 open job. Finish or close them first, then remove the client.');
    actAs($this->ws, $this->juloAdmin);
    api('POST', "jobs/{$job['id']}/archive")->assertSuccessful();
    actAs($this->ws, $this->admin);
    api('DELETE', "clients/{$id}")->assertNoContent();
});

it('lets only people who manage clients remove or bring them back', function (): void {
    actAs($this->ws, $this->viewer);
    api('DELETE', "clients/{$this->client['id']}")->assertForbidden();
    actAs($this->ws, $this->admin);
    api('DELETE', "clients/{$this->client['id']}")->assertNoContent();
    actAs($this->ws, $this->viewer);
    api('POST', "clients/{$this->client['id']}/restore")->assertForbidden();
});

it('never archives or restores another workspace’s client', function (): void {
    $other = Workspace::create('Other Holdings', ['Other Co']);
    $theirs = $other->within(fn () => Client::query()->create(['name' => 'Their client', 'emails' => [], 'phones' => [], 'company_ids' => [], 'shared' => true]));
    api('DELETE', "clients/{$theirs->id}")->assertNotFound();
    api('POST', "clients/{$theirs->id}/restore")->assertNotFound();
    expect($other->within(fn () => Client::query()->find($theirs->id))->archived_at)->toBeNull();
});

it('counts open jobs in companies the person can’t see', function (): void {
    $ekasiAdmin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $ours = api('POST', 'clients', ['name' => 'Dube Dental', 'home_company_id' => $this->ekasi, 'shared' => true])->assertCreated()->json('data');
    actAs($this->ws, $this->juloAdmin);
    api('POST', 'jobs', ['company_id' => $this->julo, 'title' => 'Network check', 'client_id' => $ours['id']])->assertCreated();
    actAs($this->ws, $ekasiAdmin);
    api('DELETE', "clients/{$ours['id']}")->assertStatus(409)->assertJsonPath('detail', 'Dube Dental still has 1 open job. Finish or close them first, then remove the client.');
});
