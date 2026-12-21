<?php

declare(strict_types=1);

require_once __DIR__.'/helpers.php';

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Support'])->json('data');
    $this->groupBox = api('POST', 'inbox/mailboxes', ['company_id' => null, 'name' => 'Gatsheni'])->json('data');
    fromEdge($this->box['address'], mimeEmail(['id' => 'job1@client.co.za']))->assertStatus(202);
});

it('turns an email into a job in one tap, linked both ways', function (): void {
    actAs($this->ws, $this->tech);
    $id = api('GET', 'inbox/conversations')->json('data.0.id');

    $job = api('POST', "inbox/conversations/{$id}/job")->assertCreated()->json('data');
    expect($job)->toMatchArray(['reference' => 'EKA-1', 'title' => 'Printer offline at reception', 'status_category' => 'open']);

    $conversation = api('GET', "inbox/conversations/{$id}")->json('data');
    expect($conversation['job'])->toMatchArray(['id' => $job['id'], 'reference' => 'EKA-1']);

    $jobPage = api('GET', "jobs/{$job['id']}")->assertOk()->json('data');
    expect($jobPage['source'])->toBe(['module' => 'inbox', 'id' => $id, 'label' => 'Printer offline at reception'])
        ->and($jobPage['description'])->toStartWith('From: Thandi Mokoena <thandi@client.co.za>')
        ->and($jobPage['owner']['id'])->toBe($this->tech->id);

    api('POST', "inbox/conversations/{$id}/job")->assertStatus(409)->assertJsonPath('detail', 'This email is already EKA-1.');

    // A later email on the thread shows in the job's history (team only).
    fromEdge($this->box['address'], mimeEmail(['id' => 'job2@client.co.za', 'in_reply_to' => 'job1@client.co.za']))->assertStatus(202);
    $history = collect(api('GET', "jobs/{$job['id']}")->json('data.activity'));
    expect($history->pluck('type'))->toContain('email_received');
});

it('asks which company a group-inbox email becomes a job in', function (): void {
    fromEdge($this->groupBox['address'], mimeEmail(['id' => 'grp@client.co.za', 'subject' => 'New app idea']))->assertStatus(202);
    $id = collect(api('GET', 'inbox/conversations?company_id=group')->json('data'))->sole()['id'];

    api('POST', "inbox/conversations/{$id}/job")->assertUnprocessable()->assertJsonPath('detail', 'Choose which company the job belongs to.');
    $job = api('POST', "inbox/conversations/{$id}/job", ['company_id' => $this->julocode, 'title' => 'Scope the new app'])->assertCreated()->json('data');
    expect($job['reference'])->toBe('JUL-1')->and($job['title'])->toBe('Scope the new app');

    // Linked job history works across companies too.
    fromEdge($this->groupBox['address'], mimeEmail(['id' => 'grp2@client.co.za', 'in_reply_to' => 'grp@client.co.za']))->assertStatus(202);
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('email_received');
});

it('needs permission to create jobs in that company', function (): void {
    $id = api('GET', 'inbox/conversations')->json('data.0.id');
    $guestish = $this->ws->addMember('group_executive');
    actAs($this->ws, $guestish);
    api('POST', "inbox/conversations/{$id}/job")->assertForbidden();
});
