<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloStaff = $this->ws->addMember('staff', 'Julocode');
});

it('lets a company admin keep saved replies that their staff can use, most used first', function (): void {
    actAs($this->ws, $this->admin);
    $thanks = api('POST', 'inbox/saved-replies', ['company_id' => $this->ekasi, 'shortcut' => 'thanks', 'title' => 'Thanks, on it', 'body' => 'Hi {first_name}, thanks. We’re on it.'])->assertCreated()->json('data.id');
    api('POST', 'inbox/saved-replies', ['company_id' => $this->ekasi, 'shortcut' => 'hours', 'title' => 'Opening hours', 'body' => 'We’re open 8–5.'])->assertCreated();
    api('POST', 'inbox/saved-replies', ['company_id' => $this->ekasi, 'shortcut' => 'Bad Name!', 'title' => 'x', 'body' => 'y'])->assertUnprocessable();

    actAs($this->ws, $this->staff);
    api('POST', "inbox/saved-replies/{$thanks}/used")->assertNoContent();
    $list = api('GET', 'inbox/saved-replies')->assertOk();
    expect($list->json('data.0.shortcut'))->toBe('thanks')
        ->and($list->json('placeholders'))->toContain('{first_name}');
    // Staff use them but can't change them.
    api('PATCH', "inbox/saved-replies/{$thanks}", ['title' => 'Changed'])->assertForbidden();
    api('POST', 'inbox/saved-replies', ['company_id' => $this->ekasi, 'shortcut' => 'mine', 'title' => 'x', 'body' => 'y'])->assertForbidden();
});

it('keeps one company’s saved replies out of another company and workspace', function (): void {
    actAs($this->ws, $this->admin);
    $id = api('POST', 'inbox/saved-replies', ['company_id' => $this->ekasi, 'shortcut' => 'thanks', 'title' => 'Thanks', 'body' => 'Thanks'])->json('data.id');

    actAs($this->ws, $this->juloStaff);
    expect(api('GET', 'inbox/saved-replies')->json('data'))->toBe([]);
    api('POST', "inbox/saved-replies/{$id}/used")->assertNotFound();

    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('inbox/saved-replies'))->assertOk()->assertJsonCount(0, 'data');
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson($other->url("inbox/saved-replies/{$id}"))->assertNotFound();
});

it('lets only group-wide managers keep group-wide replies', function (): void {
    actAs($this->ws, $this->admin);
    api('POST', 'inbox/saved-replies', ['company_id' => null, 'shortcut' => 'all', 'title' => 'All', 'body' => 'All'])->assertForbidden();

    actAs($this->ws, $this->ws->owner);
    $id = api('POST', 'inbox/saved-replies', ['company_id' => null, 'shortcut' => 'all', 'title' => 'All', 'body' => 'All'])->assertCreated()->json('data.id');
    actAs($this->ws, $this->juloStaff);
    expect(collect(api('GET', 'inbox/saved-replies')->json('data'))->pluck('id')->all())->toBe([$id]);
});
