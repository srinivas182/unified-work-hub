<?php

declare(strict_types=1);

use App\Modules\Inbox\Jobs\SendReply;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    config(['uwh.inbox.whatsapp.app_secret' => 'meta-app-secret', 'uwh.inbox.whatsapp.verify_token' => 'verify-me-123']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->sent = [];

    Http::fake(function (Request $r) {
        $url = $r->url();

        return match (true) {
            str_contains($url, '/1234567890?') => Http::response(['display_phone_number' => '+27 82 555 0101', 'verified_name' => 'Ekasi iT']),
            str_ends_with($url, '/9876543210/subscribed_apps') => Http::response(['success' => true]),
            str_ends_with($url, '/1234567890/messages') => (function () use ($r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.OUT'.count($this->sent)]]]);
            })(),
            str_contains($url, '/9876543210/message_templates') => Http::response(['data' => [
                ['name' => 'job_update', 'language' => 'en', 'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => 'Hi! Your job {{1}} is now: {{2}}.']]],
                ['name' => 'hello', 'language' => 'en', 'category' => 'UTILITY', 'components' => [['type' => 'BODY', 'text' => 'Hello from Ekasi, can we help?']]],
            ]]),
            str_contains($url, '/media-1') && ! str_contains($url, 'lookaside') => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1', 'mime_type' => 'image/jpeg']),
            str_contains($url, 'lookaside.fbsbx.com') => Http::response('JPEGDATA'),
            default => Http::response(['error' => ['message' => 'unexpected '.$url]], 500),
        };
    });
});

function connectWhatsApp(): array
{
    return api('POST', 'inbox/mailboxes/whatsapp', [
        'company_id' => test()->ekasi, 'name' => 'WhatsApp', 'phone_number_id' => '1234567890', 'account_id' => '9876543210',
        'access_token' => 'EAAG-system-user-token-0123456789',
    ])->assertCreated()->json('data');
}

/** A signed webhook from Meta to this workspace. */
function metaWebhook(array $value, ?string $secret = 'meta-app-secret'): TestResponse
{
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '9876543210', 'changes' => [['field' => 'messages', 'value' => [
        'messaging_product' => 'whatsapp',
        'metadata' => ['display_phone_number' => '27825550101', 'phone_number_id' => '1234567890'],
        ...$value,
    ]]]]]], JSON_THROW_ON_ERROR);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, (string) $secret)];

    return test()->call('POST', test()->ws->url('whatsapp/webhook'), [], [], [], $server, $body);
}

function waText(string $id, string $text, ?int $at = null): array
{
    return [
        'contacts' => [['profile' => ['name' => 'Thandi Mokoena'], 'wa_id' => '27821234567']],
        'messages' => [['from' => '27821234567', 'id' => $id, 'timestamp' => (string) ($at ?? time()), 'type' => 'text', 'text' => ['body' => $text]]],
    ];
}

it('connects a WhatsApp number and points its webhooks at the workspace', function (): void {
    actAs($this->ws, $this->admin);
    $box = connectWhatsApp();
    expect($box)->toMatchArray(['kind' => 'whatsapp', 'address' => '+27 82 555 0101', 'status' => 'active', 'problem' => null])
        ->and($box)->not->toHaveKey('credentials');
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/subscribed_apps')
        && $r['override_callback_uri'] === 'https://'.$this->ws->host().'/api/v1/whatsapp/webhook' && $r['verify_token'] === 'verify-me-123');

    actAs($this->ws, $this->tech);
    api('POST', 'inbox/mailboxes/whatsapp', ['company_id' => $this->ekasi, 'name' => 'x', 'phone_number_id' => '1', 'account_id' => '2', 'access_token' => str_repeat('x', 30)])->assertUnprocessable();
});

it('answers Meta’s webhook check only with the right token', function (): void {
    $this->get($this->ws->url('whatsapp/webhook?hub.mode=subscribe&hub.verify_token=verify-me-123&hub.challenge=4242'))->assertOk()->assertSee('4242');
    $this->get($this->ws->url('whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=4242'))->assertForbidden();
});

it('puts customer WhatsApps in the inbox, refuses unsigned webhooks, and tracks delivery', function (): void {
    actAs($this->ws, $this->admin);
    connectWhatsApp();
    metaWebhook(waText('wamid.IN1', 'Hi, my laptop won’t switch on'), 'wrong-secret')->assertUnauthorized();
    metaWebhook(waText('wamid.IN1', 'Hi, my laptop won’t switch on'))->assertOk();
    metaWebhook(waText('wamid.IN1', 'Hi, my laptop won’t switch on'))->assertOk(); // Meta retries: stored once
    metaWebhook(waText('wamid.IN2', 'Can someone come today?'))->assertOk();
    metaWebhook([
        'contacts' => [['profile' => ['name' => 'Thandi Mokoena'], 'wa_id' => '27821234567']],
        'messages' => [['from' => '27821234567', 'id' => 'wamid.IN3', 'timestamp' => (string) time(), 'type' => 'image', 'image' => ['id' => 'media-1', 'caption' => 'This is the screen', 'mime_type' => 'image/jpeg']]],
    ])->assertOk();

    actAs($this->ws, $this->tech);
    $list = api('GET', 'inbox/conversations')->json('data');
    expect($list)->toHaveCount(1)->and($list[0])->toMatchArray(['channel' => 'whatsapp', 'subject' => 'Hi, my laptop won’t switch on', 'message_count' => 3])
        ->and($list[0]['contact'])->toBe(['email' => null, 'phone' => '+27821234567', 'name' => 'Thandi Mokoena']);
    $c = api('GET', "inbox/conversations/{$list[0]['id']}")->json('data');
    expect($c['reply_window_closes_at'])->not->toBeNull()
        ->and($c['messages'][2])->toMatchArray(['kind' => 'image', 'text' => 'This is the screen'])
        ->and($c['messages'][2]['attachments'][0])->toMatchArray(['mime' => 'image/jpeg', 'size' => 8]);

    // Reply inside the 24-hour window: free text.
    api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => 'We’ll be there at 2pm.'])->assertCreated();
    expect($this->sent[0])->toMatchArray(['to' => '27821234567', 'type' => 'text', 'text' => ['body' => 'We’ll be there at 2pm.', 'preview_url' => false]]);

    metaWebhook(['statuses' => [['id' => 'wamid.OUT1', 'status' => 'read', 'timestamp' => (string) time(), 'recipient_id' => '27821234567']]])->assertOk();
    metaWebhook(['statuses' => [['id' => 'wamid.OUT1', 'status' => 'delivered', 'timestamp' => (string) time(), 'recipient_id' => '27821234567']]])->assertOk();
    expect(api('GET', "inbox/conversations/{$c['id']}")->json('data.messages.3.delivery'))->toBe('read');
});

it('only allows approved templates after the 24-hour window', function (): void {
    actAs($this->ws, $this->admin);
    connectWhatsApp();
    metaWebhook(waText('wamid.OLD', 'Hello?', time() - 26 * 3600))->assertOk();
    $id = api('GET', 'inbox/conversations')->json('data.0.id');

    api('POST', "inbox/conversations/{$id}/replies", ['body' => 'Sorry for the delay'])->assertStatus(409)
        ->assertJsonPath('type', fn (string $t) => str_ends_with($t, 'window-closed'));
    $box = collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->sole();
    expect(collect(api('GET', "inbox/mailboxes/{$box['id']}/templates")->json('data'))->pluck('name')->all())->toBe(['job_update', 'hello']);

    api('POST', "inbox/conversations/{$id}/template", ['name' => 'hello', 'language' => 'en', 'parameters' => ['x']])->assertUnprocessable();
    api('POST', "inbox/conversations/{$id}/template", ['name' => 'nope', 'language' => 'en'])->assertUnprocessable();
    api('POST', "inbox/conversations/{$id}/template", ['name' => 'hello', 'language' => 'en'])->assertCreated();
    expect($this->sent[0])->toMatchArray(['type' => 'template', 'template' => ['name' => 'hello', 'language' => ['code' => 'en']]])
        ->and(api('GET', "inbox/conversations/{$id}")->json('data.messages.1'))->toMatchArray(['kind' => 'template', 'text' => 'Hello from Ekasi, can we help?']);
});

it('turns a WhatsApp into a job and tells the client when it is done', function (): void {
    actAs($this->ws, $this->admin);
    $box = connectWhatsApp();
    api('PUT', "inbox/mailboxes/{$box['id']}/job-updates", ['job_updates' => ['template' => 'job_update', 'language' => 'en', 'when' => 'done']])
        ->assertOk()->assertJsonPath('data.job_updates.template', 'job_update');
    metaWebhook(waText('wamid.J1', 'My printer is jammed'))->assertOk();
    $id = api('GET', 'inbox/conversations')->json('data.0.id');

    $job = api('POST', "inbox/conversations/{$id}/job")->assertCreated()->json('data');
    expect(api('GET', "jobs/{$job['id']}")->json('data.description'))->toStartWith('From: Thandi Mokoena <+27821234567>');

    api('PATCH', "jobs/{$job['id']}", ['status' => 'in-progress'])->assertOk();
    expect($this->sent)->toHaveCount(0); // only when done
    api('PATCH', "jobs/{$job['id']}", ['status' => 'done'])->assertOk();
    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['template']['components'][0]['parameters'])->toBe([['type' => 'text', 'text' => 'EKA-1'], ['type' => 'text', 'text' => 'Done']]);

    // The client's next message shows in the job's history.
    metaWebhook(waText('wamid.J2', 'Thank you!'))->assertOk();
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('whatsapp_received');
});

it('ignores numbers that belong to another workspace', function (): void {
    actAs($this->ws, $this->admin);
    connectWhatsApp();
    $other = Workspace::create('Other Group');
    $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => '1234567890'], ...waText('wamid.X', 'hi')]]]]]]);
    $this->call('POST', $other->url('whatsapp/webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', (string) $body, 'meta-app-secret')], (string) $body)->assertOk();
    expect($this->ws->within(fn () => Message::query()->count()))->toBe(0)
        ->and(Mailbox::class)->toBeString();
});

it('doesn’t send a reply twice when WhatsApp took it but the answer timed out', function (): void {
    actAs($this->ws, $this->admin);
    connectWhatsApp();
    metaWebhook(waText('wamid.IN1', 'Hi, my laptop won’t switch on'))->assertOk();
    $c = api('GET', 'inbox/conversations')->json('data.0');
    Queue::fake();
    $reply = api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => 'We’ll be there at 2pm.'])->assertCreated()->json('data');
    $job = Queue::pushed(SendReply::class)->first();

    // Meta receives it, but its answer never comes back.
    $posts = [];
    Http::swap(new Factory(app('events'))); // replace the friendly fake from beforeEach
    Http::fake(function (Request $r) use (&$posts) {
        if (str_ends_with($r->url(), '/1234567890/messages')) {
            $posts[] = $r->data();
            throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds');
        }

        return Http::response([], 404);
    });
    expect(fn () => app()->call([$job, 'handle']))->toThrow(ConnectionException::class);
    expect($posts)->toHaveCount(1)->and($posts[0]['biz_opaque_callback_data'])->toBe($reply['id']);
    // The queue tries again: it can't know whether it went, so it doesn't send it again.
    app()->call([$job, 'handle']);
    $job->failed(null);
    expect($posts)->toHaveCount(1)
        ->and($this->ws->within(fn () => Message::query()->find($reply['id']))->delivery)->toBe('unsure');

    // Meta's status for it names our message: now we know it went.
    metaWebhook(['statuses' => [['id' => 'wamid.LATE', 'status' => 'delivered', 'timestamp' => (string) time(), 'recipient_id' => '27821234567',
        'biz_opaque_callback_data' => $reply['id']]]])->assertOk();
    $m = $this->ws->within(fn () => Message::query()->find($reply['id']));
    expect($m->external_id)->toBe('wamid.LATE')->and($m->delivery)->toBe('delivered');
});

it('tries a reply again when WhatsApp refused it outright, and sends it once', function (): void {
    actAs($this->ws, $this->admin);
    connectWhatsApp();
    metaWebhook(waText('wamid.IN1', 'Hi'))->assertOk();
    $c = api('GET', 'inbox/conversations')->json('data.0');
    Queue::fake();
    $reply = api('POST', "inbox/conversations/{$c['id']}/replies", ['body' => 'Hello!'])->assertCreated()->json('data');
    $job = Queue::pushed(SendReply::class)->first();
    $posts = 0;
    Http::swap(new Factory(app('events')));
    Http::fake(function (Request $r) use (&$posts) {
        $posts++;

        return $posts === 1 ? Http::response(['error' => ['message' => 'Service temporarily unavailable', 'code' => 2]], 503)
            : Http::response(['messages' => [['id' => 'wamid.OK']]]);
    });
    expect(fn () => app()->call([$job, 'handle']))->toThrow(RequestException::class);
    expect($this->ws->within(fn () => Message::query()->find($reply['id']))->delivery)->toBe('queued');
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']); // a stray extra run changes nothing
    expect($posts)->toBe(2)->and($this->ws->within(fn () => Message::query()->find($reply['id']))->delivery)->toBe('sent');
});

it('stores a WhatsApp once when Meta delivers the same message twice at the same moment', function (): void {
    actAs($this->ws, $this->admin);
    $box = connectWhatsApp();
    metaWebhook(waText('wamid.FIRST', 'Hello'))->assertOk();
    $first = $this->ws->within(fn () => Message::query()->where('external_id', 'wamid.FIRST')->firstOrFail());
    // Meta's parallel copy is saved just after our "seen it already?" check.
    $raced = false;
    DB::listen(function (QueryExecuted $q) use (&$raced, $first): void {
        if (! $raced && str_contains($q->sql, 'exists') && in_array('wamid.DUP', $q->bindings, true)) {
            $raced = true;
            DB::table('inbox_messages')->insert(['id' => (string) Str::uuid7(), 'group_id' => $first->group_id, 'company_id' => $first->company_id,
                'conversation_id' => $first->conversation_id, 'mailbox_id' => $first->mailbox_id, 'direction' => 'in', 'kind' => 'text', 'external_id' => 'wamid.DUP',
                'to' => '[]', 'cc' => '[]', 'subject' => 'x', 'delivery' => 'received', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
    });
    metaWebhook(waText('wamid.DUP', 'Are you open today?'))->assertOk();
    expect($raced)->toBeTrue()
        ->and($this->ws->within(fn () => Message::query()->where('mailbox_id', $box['id'])->where('external_id', 'wamid.DUP')->count()))->toBe(1);
});
