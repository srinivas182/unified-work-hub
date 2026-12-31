<?php

declare(strict_types=1);

require_once __DIR__.'/helpers.php';

use App\Modules\Inbox\Jobs\SyncMailbox;
use App\Modules\Inbox\Models\Mailbox;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('local');
    config([
        'uwh.inbox.google.client_id' => 'google-client', 'uwh.inbox.google.client_secret' => 'google-secret',
        'uwh.inbox.microsoft.client_id' => 'ms-client', 'uwh.inbox.microsoft.client_secret' => 'ms-secret',
    ]);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->raw = mimeEmail(['id' => 'g1@client.co.za', 'to' => 'support@ekasi.co.za']);
    $this->refreshRefused = false;

    Http::fake(function (Request $r) {
        $url = $r->url();
        $b64 = rtrim(strtr(base64_encode($this->raw), '+/', '-_'), '=');

        return match (true) {
            str_starts_with($url, 'https://oauth2.googleapis.com/token') => $this->refreshRefused && ($r['grant_type'] ?? '') === 'refresh_token'
                ? Http::response(['error' => 'invalid_grant'], 400)
                : Http::response(['access_token' => 'ya29.token', 'refresh_token' => 'refresh-1', 'expires_in' => 3600]),
            str_ends_with($url, '/users/me/profile') => Http::response(['emailAddress' => 'Support@Ekasi.co.za', 'historyId' => '1000']),
            str_contains($url, '/users/me/messages?') => Http::response(['messages' => [['id' => 'm1', 'threadId' => 't1']]]),
            str_contains($url, '/users/me/messages/m1') => Http::response(['id' => 'm1', 'threadId' => 't1', 'raw' => $b64]),
            str_contains($url, '/users/me/history') => Http::response(['historyId' => '1001']),
            str_ends_with($url, '/users/me/messages/send') => Http::response(['id' => 'sent-1', 'threadId' => 't1']),
            str_starts_with($url, 'https://login.microsoftonline.com/') => Http::response(['access_token' => 'ms-token', 'refresh_token' => 'ms-refresh', 'expires_in' => 3600]),
            str_contains($url, 'graph.microsoft.com/v1.0/me?') => Http::response(['mail' => 'help@ekasi.co.za']),
            str_contains($url, '/messages/delta') => Http::response(['value' => [['id' => 'AAMk1', 'conversationId' => 'conv-1'], ['id' => 'gone', '@removed' => ['reason' => 'deleted']]], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/mailFolders/inbox/messages/delta?$deltatoken=abc']),
            str_contains($url, '/me/messages/AAMk1/$value') => Http::response($this->raw),
            str_ends_with($url, '/me/sendMail') => Http::response('', 202),
            default => Http::response(['error' => 'unexpected '.$url], 500),
        };
    });
});

function connectGoogle(): array
{
    $url = api('POST', 'inbox/mailboxes/connect', ['provider' => 'google', 'company_id' => test()->ekasi, 'name' => 'Support'])->assertOk()->json('url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($url)->toStartWith('https://accounts.google.com/')
        ->and($q['redirect_uri'])->toBe('https://app.uwh.test/api/v1/inbox/oauth/relay')
        ->and($q['access_type'])->toBe('offline')
        ->and($q['state'])->toStartWith(test()->ws->group->slug.'~');

    return $q;
}

it('connects a Google mailbox through the shared relay and brings mail in', function (): void {
    actAs($this->ws, $this->admin);
    $q = connectGoogle();

    // The provider returns to the shared app address, which only bounces to the workspace.
    $relay = $this->get('http://app.uwh.test/api/v1/inbox/oauth/relay?'.http_build_query(['state' => $q['state'], 'code' => 'auth-code']))->assertRedirect();
    $target = $relay->headers->get('Location');
    expect($target)->toStartWith('https://'.$this->ws->host().'/api/v1/inbox/oauth/callback?');
    $target = str_replace('https://', 'http://', $target);
    $this->get('http://app.uwh.test/api/v1/inbox/oauth/relay?state=evil.example.com~x')->assertStatus(400);

    $done = $this->withHeader('Origin', $this->origin)->get($target)->assertRedirect()->headers->get('Location');
    expect($done)->toContain('/settings/inbox?connect=done');

    $box = collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->sole();
    expect($box)->toMatchArray(['kind' => 'google', 'address' => 'support@ekasi.co.za', 'status' => 'active', 'sends_from' => 'support@ekasi.co.za']);
    $c = api('GET', 'inbox/conversations')->json('data');
    expect($c)->toHaveCount(1)->and($c[0]['subject'])->toBe('Printer offline at reception');

    // Tokens are encrypted at rest.
    $stored = $this->ws->within(fn () => DB::table('inbox_mailboxes')->whereNotNull('credentials')->value('credentials'));
    expect($stored)->not->toContain('ya29.token');

    // A used state can't be replayed.
    expect($this->withHeader('Origin', $this->origin)->get($target)->headers->get('Location'))->toContain('connect=expired');

    // Replies go out from the real mailbox, in the same Gmail thread.
    api('POST', "inbox/conversations/{$c[0]['id']}/replies", ['body' => 'On it.'])->assertCreated();
    Http::assertSent(function (Request $r): bool {
        if (! str_ends_with($r->url(), '/messages/send')) {
            return false;
        }
        $mime = base64_decode(strtr($r['raw'], '-_', '+/'));

        return $r['threadId'] === 't1' && str_contains($mime, 'In-Reply-To: <g1@client.co.za>') && str_contains($mime, 'From: Ekasi iT Solutions <support@ekasi.co.za>');
    });
});

it('only finishes a connection for the person who started it', function (): void {
    actAs($this->ws, $this->admin);
    $q = connectGoogle();
    actAs($this->ws, $this->ws->owner);
    $location = $this->withHeader('Origin', $this->origin)
        ->get($this->ws->url('inbox/oauth/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c'])))->headers->get('Location');
    expect($location)->toContain('connect=expired')->and(collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->all())->toBe([]);
});

it('marks a mailbox for reconnecting when the provider refuses our access', function (): void {
    actAs($this->ws, $this->admin);
    $q = connectGoogle();
    $this->withHeader('Origin', $this->origin)->get($this->ws->url('inbox/oauth/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c'])));
    $box = collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->sole();

    $this->ws->within(fn () => Mailbox::query()->whereKey($box['id'])->update(['credentials' => encrypt(json_encode(['access_token' => 'old', 'refresh_token' => 'r', 'expires_at' => 1]), false)]));
    $this->refreshRefused = true;
    SyncMailbox::dispatchSync($this->ws->group->id, $this->ekasi, $box['id']);

    $after = collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->sole();
    expect($after['status'])->toBe('needs_reconnect')->and($after['problem'])->toContain('Connect it again');
    $c = api('GET', 'inbox/conversations')->json('data.0.id');
    api('POST', "inbox/conversations/{$c}/replies", ['body' => 'Hi'])->assertStatus(409);
});

it('connects Microsoft 365 and reads the inbox delta', function (): void {
    actAs($this->ws, $this->admin);
    $url = api('POST', 'inbox/mailboxes/connect', ['provider' => 'microsoft', 'company_id' => $this->ekasi, 'name' => 'Help'])->json('url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($url)->toStartWith('https://login.microsoftonline.com/common/oauth2/v2.0/authorize')->and($q['scope'])->toContain('Mail.Send');
    $this->withHeader('Origin', $this->origin)->get($this->ws->url('inbox/oauth/callback?'.http_build_query(['state' => $q['state'], 'code' => 'c'])));

    expect(collect(api('GET', 'inbox/mailboxes')->json('data'))->reject(fn (array $m): bool => $m['kind'] === 'forwarding')->sole()['address'])->toBe('help@ekasi.co.za')
        ->and(api('GET', 'inbox/conversations')->json('data'))->toHaveCount(1);
    $id = api('GET', 'inbox/conversations')->json('data.0.id');
    api('POST', "inbox/conversations/{$id}/replies", ['body' => 'Thanks'])->assertCreated();
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/me/sendMail') && str_contains((string) base64_decode($r->body()), 'In-Reply-To: <g1@client.co.za>'));
});

it('says when a provider is not switched on and lets admins disconnect a mailbox', function (): void {
    config(['uwh.inbox.google.client_id' => null]);
    actAs($this->ws, $this->admin);
    api('POST', 'inbox/mailboxes/connect', ['provider' => 'google', 'company_id' => $this->ekasi, 'name' => 'S'])->assertUnprocessable();
    expect(api('GET', 'inbox/mailboxes')->json('providers'))->toBe(['microsoft' => true, 'google' => false]);

    $box = api('POST', 'inbox/mailboxes', ['company_id' => $this->ekasi, 'name' => 'Fwd'])->json('data');
    api('DELETE', "inbox/mailboxes/{$box['id']}")->assertNoContent();
    expect(collect(api('GET', 'inbox/mailboxes')->json('data'))->firstWhere('id', $box['id'])['status'])->toBe('disconnected');
    fromEdge($box['address'], mimeEmail())->assertNotFound();
});
