<?php

declare(strict_types=1);

require_once __DIR__.'/helpers.php';

use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Notifications\NewEmailOnYourConversation;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/* Sprint 57G (ADR-0164): spam protection for readable inbox addresses. */

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->juloStaff = $this->ws->addMember('staff', 'Julocode');
    $this->address = 'ekasi-it-solutions@in.uwh.test';
});

/** Reads the workspace's own rows (as the app does, inside its tenant context). */
function inWs(Closure $fn): mixed
{
    return app(TenantContextManager::class)->run(new TenantContext(test()->ws->group->id, array_values(test()->ws->companies)), $fn);
}

function spamCount(string $status): int
{
    return inWs(fn () => Conversation::query()->where('status', $status)->count());
}

function kept(string $subject): bool
{
    return inWs(fn () => Message::query()->where('subject', $subject)->exists());
}

it('puts email that fails the sender checks in Possible spam, with no alerts, and lets people say it isn’t spam', function (): void {
    fromEdge($this->address, mimeEmail(['from' => 'Bank <alerts@bank-security.example>', 'subject' => 'Verify your account',
        'headers' => ['Authentication-Results: mx.cloudflare.net; spf=fail smtp.mailfrom=bank-security.example; dkim=none; dmarc=fail']]))->assertStatus(202);
    fromEdge($this->address, mimeEmail(['subject' => 'Printer offline']))->assertStatus(202);

    actAs($this->ws, $this->admin);
    $open = api('GET', 'inbox/conversations')->json('data');
    expect(collect($open)->pluck('subject')->all())->toBe(['Printer offline']);
    expect(collect(api('GET', 'inbox/conversations?status=any')->json('data'))->pluck('subject')->all())->toBe(['Printer offline']);
    $spam = api('GET', 'inbox/conversations?status=spam')->json('data');
    expect($spam)->toHaveCount(1)->and($spam[0]['subject'])->toBe('Verify your account');

    // A reply in the spam thread stays in Possible spam (it doesn't reopen).
    $msg = inWs(fn () => Message::query()->where('subject', 'Verify your account')->firstOrFail());
    fromEdge($this->address, mimeEmail(['from' => 'alerts@bank-security.example', 'subject' => 'Re: Verify your account', 'in_reply_to' => $msg->message_id]))->assertStatus(202);
    expect(inWs(fn () => Conversation::query()->findOrFail($spam[0]['id'])->status))->toBe('spam');

    // Not spam: back in the normal list.
    api('PATCH', "inbox/conversations/{$spam[0]['id']}", ['status' => 'open'])->assertOk();
    expect(api('GET', 'inbox/conversations')->json('data'))->toHaveCount(2);
    // And the other way: anyone who can reply can mark one as spam.
    actAs($this->ws, $this->tech);
    api('PATCH', "inbox/conversations/{$open[0]['id']}", ['status' => 'spam'])->assertOk();
    expect(spamCount('spam'))->toBe(1);
    Notification::assertNotSentTo([$this->admin, $this->tech], NewEmailOnYourConversation::class);
});

it('blocks a sender: their next emails are dropped without a bounce, and can be unblocked', function (): void {
    fromEdge($this->address, mimeEmail(['from' => 'Spammer <offers@cheap-deals.example>', 'subject' => 'Cheap deals']))->assertStatus(202);
    actAs($this->ws, $this->tech);
    $id = api('GET', 'inbox/conversations')->json('data.0.id');

    $b = api('POST', "inbox/conversations/{$id}/block-sender")->assertCreated()->json('data');
    expect($b['address'])->toBe('offers@cheap-deals.example')
        ->and(inWs(fn () => Conversation::query()->findOrFail($id)->status))->toBe('spam');

    // Accepted (202, so spammers learn nothing) but not kept.
    fromEdge($this->address, mimeEmail(['from' => 'offers@cheap-deals.example', 'subject' => 'More deals']))->assertStatus(202);
    expect(kept('More deals'))->toBeFalse();
    // Someone else at that domain still gets through.
    fromEdge($this->address, mimeEmail(['from' => 'sales@cheap-deals.example', 'subject' => 'Hello']))->assertStatus(202);
    expect(kept('Hello'))->toBeTrue();

    // The whole domain, but never a big public service.
    api('POST', "inbox/conversations/{$id}/block-sender", ['whole_domain' => true])->assertCreated()->assertJsonPath('data.address', '@cheap-deals.example');
    fromEdge($this->address, mimeEmail(['from' => 'news@cheap-deals.example', 'subject' => 'News']))->assertStatus(202);
    expect(kept('News'))->toBeFalse();
    fromEdge($this->address, mimeEmail(['from' => 'someone@gmail.com', 'subject' => 'From Gmail']))->assertStatus(202);
    $gmail = api('GET', 'inbox/conversations')->json('data.0.id');
    api('POST', "inbox/conversations/{$gmail}/block-sender", ['whole_domain' => true])->assertStatus(422)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/public-domain');

    $list = api('GET', 'inbox/blocked-senders')->assertOk()->json('data');
    expect(collect($list)->pluck('address')->all())->toEqualCanonicalizing(['offers@cheap-deals.example', '@cheap-deals.example'])
        ->and(collect($list)->firstWhere('address', 'offers@cheap-deals.example')['times_blocked'])->toBe(1);

    // Another company's staff don't see Ekasi's blocks, and can't remove them.
    actAs($this->ws, $this->juloStaff);
    expect(api('GET', 'inbox/blocked-senders')->json('data'))->toBe([]);
    api('DELETE', 'inbox/blocked-senders/'.$list[0]['id'])->assertNotFound();
    // Nor can another workspace.
    $other = Workspace::create();
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url('inbox/blocked-senders'))->assertOk()->assertJsonCount(0, 'data');
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson($other->url('inbox/blocked-senders/'.$list[0]['id']))->assertNotFound();

    actAs($this->ws, $this->tech);
    foreach ($list as $row) {
        api('DELETE', "inbox/blocked-senders/{$row['id']}")->assertNoContent();
    }
    fromEdge($this->address, mimeEmail(['from' => 'offers@cheap-deals.example', 'subject' => 'Back again']))->assertStatus(202);
    expect(kept('Back again'))->toBeTrue();
});

it('limits one sender to 20 emails an hour, then Possible spam, then not kept', function (): void {
    config(['uwh.inbox.per_sender_hourly' => 3, 'uwh.inbox.per_sender_hourly_drop' => 5]);
    foreach (range(1, 7) as $n) {
        fromEdge($this->address, mimeEmail(['from' => 'flood@noisy.example', 'subject' => "Flood {$n}"]))->assertStatus(202);
    }
    $kept = inWs(fn () => Message::query()->where('from_email', 'flood@noisy.example')->count());
    expect($kept)->toBe(5)
        ->and(spamCount('open'))->toBe(3)
        ->and(spamCount('spam'))->toBe(2);
    // Other senders aren't affected.
    fromEdge($this->address, mimeEmail(['subject' => 'Real customer']))->assertStatus(202);
    expect(inWs(fn () => Conversation::query()->where('subject', 'Real customer')->value('status')))->toBe('open');
});

it('gives an address a hard-to-guess replacement; the old one stops working', function (): void {
    actAs($this->ws, $this->admin);
    $box = collect(api('GET', 'inbox/mailboxes?manage=1')->json('data'))->firstWhere('address', $this->address);

    $new = api('POST', "inbox/mailboxes/{$box['id']}/new-address", ['hard_to_guess' => true])->assertOk()->json('data.address');
    expect($new)->toMatch('/^ekasi-it-solutions-[a-z2-9]{6}@in\.uwh\.test$/');

    fromEdge($this->address, mimeEmail(['subject' => 'Old address']))->assertStatus(404);
    fromEdge($new, mimeEmail(['subject' => 'New address']))->assertStatus(202);
    expect(kept('New address'))->toBeTrue();

    // Back to a plain readable one, if they prefer.
    $plain = api('POST', "inbox/mailboxes/{$box['id']}/new-address")->assertOk()->json('data.address');
    expect($plain)->toBe($this->address);
    fromEdge($new, mimeEmail(['subject' => 'Gone']))->assertStatus(404);

    // Only people who set up inboxes.
    actAs($this->ws, $this->tech);
    api('POST', "inbox/mailboxes/{$box['id']}/new-address", ['hard_to_guess' => true])->assertNotFound();
});

it('deletes Possible spam after the keep time, but keeps spam turned into a job and everything else (57H)', function (): void {
    config(['uwh.inbox.spam_keep_days' => 30]);
    fromEdge($this->address, mimeEmail(['from' => 'old@spam.example', 'subject' => 'Old spam', 'attachment' => ['offer.pdf', '%PDF-1.4 old']]))->assertStatus(202);
    fromEdge($this->address, mimeEmail(['from' => 'new@spam.example', 'subject' => 'New spam']))->assertStatus(202);
    fromEdge($this->address, mimeEmail(['subject' => 'Old real email']))->assertStatus(202);
    actAs($this->ws, $this->admin);
    foreach (api('GET', 'inbox/conversations')->json('data') as $c) {
        if ($c['subject'] !== 'Old real email') {
            api('PATCH', "inbox/conversations/{$c['id']}", ['status' => 'spam'])->assertOk();
        }
    }
    $file = inWs(fn () => Attachment::query()->value('path'));
    expect(Storage::disk('local')->exists($file))->toBeTrue();
    inWs(fn () => Conversation::query()->whereIn('subject', ['Old spam', 'Old real email'])->update(['last_message_at' => now()->subDays(31)]));

    $this->artisan('inbox:clean-spam')->assertSuccessful();

    expect(inWs(fn () => Conversation::query()->pluck('subject')->sort()->values()->all()))->toBe(['New spam', 'Old real email'])
        ->and(kept('Old spam'))->toBeFalse()
        ->and(Storage::disk('local')->exists($file))->toBeFalse();
    expect(api('GET', 'inbox/mailboxes')->json('spam_keep_days'))->toBe(30);
});
