<?php

declare(strict_types=1);

use App\Modules\Developers\Models\ApiKey;
use App\Modules\Developers\Models\EventDelivery;
use App\Modules\Developers\Services\ApiKeys;
use App\Modules\Developers\Services\Webhooks;
use App\Support\Security\PublicHost;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 45B (ADR-0128): the public API. Done-when: a partner connects
 * through the public API — with a key the owner made, it reads and creates
 * jobs in that one company, and receives signed webhooks when things change.
 */
beforeEach(function (): void {
    PublicHost::resolveWith(fn (string $host): array => $host === 'intranet.partner.example' ? ['10.0.0.5'] : ['196.25.1.10']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->staff = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', "companies/{$this->ekasi}/modules/developers", ['on' => true])->assertOk();
});

afterEach(fn () => PublicHost::resolveWith(null));

function partner(object $t, string $key, string $method, string $path, array $body = []): TestResponse
{
    // A partner's system: no browser session, only the key.
    $t->flushSession();
    app('auth')->forgetGuards();

    $response = $t->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json'])->json($method, 'http://'.$t->ws->host().'/api/v1/'.$path, $body);
    $t->flushHeaders();

    return $response;
}

function makeKey(array $scopes = ['work.read', 'work.write'], ?int $days = null): array
{
    return api('POST', 'developers/keys', ['company_id' => test()->ekasi, 'name' => 'Sage sync', 'scopes' => $scopes, 'expires_in_days' => $days])->assertCreated()->json('data');
}

it('lets a partner connect with a key: check it, read jobs, create a job, get a signed webhook', function (): void {
    Http::fake(['https://erp.partner.example/*' => Http::response(['ok' => true])]);
    $hook = api('POST', 'developers/webhooks', ['company_id' => $this->ekasi, 'url' => 'https://erp.partner.example/uwh', 'events' => ['job.created', 'job.status_changed']])
        ->assertCreated()->json('data');
    expect($hook['secret'])->toStartWith('whsec_');
    $made = makeKey();
    expect($made['key'])->toStartWith('uwh_live_')->and($made['scopes'])->toContain('developers.me')->and($made['status'])->toBe('on');
    // The key is never shown again, and only its hash is stored.
    expect(json_encode(api('GET', 'developers', ['company_id' => $this->ekasi])->assertOk()->json('data.keys')))->not->toContain($made['key']);
    expect($this->ws->within(fn () => DB::table('api_keys')->where('id', $made['id'])->value('key_hash')))->toBe(hash('sha256', $made['key']));

    partner($this, $made['key'], 'GET', 'developers/me')->assertOk()->assertJsonPath('data.company.name', 'Ekasi iT Solutions')->assertJsonPath('data.key.name', 'Sage sync');
    // company_id is filled in from the key.
    $job = partner($this, $made['key'], 'POST', 'jobs', ['title' => 'Install router at Soweto branch'])->assertCreated()->json('data');
    expect($job['company_id'])->toBe($this->ekasi);
    partner($this, $made['key'], 'GET', 'jobs')->assertOk()->assertJsonFragment(['title' => 'Install router at Soweto branch']);
    partner($this, $made['key'], 'GET', "jobs/{$job['id']}")->assertOk();
    // The key's activity: route and answer, newest first.
    actAs($this->ws, $this->admin);
    expect(api('GET', "developers/keys/{$made['id']}/requests")->assertOk()->json('data.0'))->toMatchArray(['method' => 'GET', 'route' => 'jobs.show', 'status' => 200]);

    $sent = Http::recorded(fn (HttpRequest $r): bool => $r->url() === 'https://erp.partner.example/uwh' && $r->header('Uwh-Event-Type') === ['job.created'])->first();
    expect($sent)->not->toBeNull();
    [$r] = $sent;
    [$t, $v1] = explode(',', $r->header('Uwh-Signature')[0]);
    $time = (int) substr($t, 2);
    expect(substr($v1, 3))->toBe(hash_hmac('sha256', "{$time}.".$r->body(), $hook['secret']))
        ->and($r['data'])->toEqual(['object' => 'job', 'id' => $job['id']])->and($r['company_id'])->toBe($this->ekasi);
    // The webhook's log shows it arrived; the audit log names the key.
    expect($this->ws->within(fn () => DB::table('audit_events')->where('action', 'work.job.created')->value('actor_name')))->toContain('via API key “Sage sync”');
    actAs($this->ws, $this->admin);
    expect(api('GET', "developers/webhooks/{$hook['id']}/deliveries")->assertOk()->json('data.0'))->toMatchArray(['event' => 'job.created', 'status' => 'delivered']);
});

it('keeps keys to their scopes, their company and the routes open to them', function (): void {
    $read = makeKey(['work.read']);
    partner($this, $read['key'], 'GET', 'jobs')->assertOk();
    partner($this, $read['key'], 'POST', 'jobs', ['title' => 'Nope'])->assertForbidden()->assertJsonPath('type', fn (string $t) => str_ends_with($t, 'missing-scope'));
    partner($this, $read['key'], 'GET', 'clients')->assertForbidden();
    // Settings, people and other non-public routes are never open to keys.
    partner($this, $read['key'], 'GET', 'developers', ['company_id' => $this->ekasi])->assertForbidden()->assertJsonPath('type', fn (string $t) => str_ends_with($t, 'not-in-public-api'));
    partner($this, $read['key'], 'GET', 'me')->assertForbidden();
    // Another company: refused outright, and its jobs never show.
    partner($this, $read['key'], 'GET', 'jobs?company_id='.$this->julo)->assertForbidden();
});

it('answers the same for unknown, turned-off and expired keys, and stops when the module is off', function (): void {
    $made = makeKey(['work.read'], 30);
    partner($this, 'uwh_live_'.str_repeat('x', 40), 'GET', 'jobs')->assertUnauthorized();
    partner($this, $made['key'], 'GET', 'jobs')->assertOk();

    $this->travel(31)->days();
    partner($this, $made['key'], 'GET', 'jobs')->assertUnauthorized();
    $this->travelBack();

    actAs($this->ws, $this->admin);
    $second = makeKey(['work.read']);
    api('POST', "developers/keys/{$second['id']}/revoke")->assertOk()->assertJsonPath('data.status', 'off');
    partner($this, $second['key'], 'GET', 'jobs')->assertUnauthorized();

    actAs($this->ws, $this->admin);
    $third = makeKey(['work.read']);
    api('PUT', "companies/{$this->ekasi}/modules/developers", ['on' => false])->assertOk();
    partner($this, $third['key'], 'GET', 'jobs')->assertUnauthorized();
});

it('gives partners and owners the public API file, with only what keys can reach', function (): void {
    $made = makeKey(['work.read']);
    $spec = partner($this, $made['key'], 'GET', 'developers/openapi.json')->assertOk()->json();
    expect(array_keys($spec['paths']))->toContain('/jobs', '/developers/me')->not->toContain('/developers', '/me', '/people/{membership}')
        ->and($spec['paths']['/jobs']['post']['security'])->toBe([['apiKey' => ['work.write']]]);
    actAs($this->ws, $this->admin);
    api('GET', 'developers/openapi.json', ['company_id' => $this->ekasi])->assertOk();
    actAs($this->ws, $this->staff);
    api('GET', 'developers/openapi.json', ['company_id' => $this->ekasi])->assertForbidden();
});

it('only works from the addresses its owner chose', function (): void {
    api('POST', 'developers/keys', ['company_id' => $this->ekasi, 'name' => 'Bad', 'scopes' => ['work.read'], 'allowed_ips' => ['not-an-ip']])->assertUnprocessable();
    $made = api('POST', 'developers/keys', ['company_id' => $this->ekasi, 'name' => 'Office', 'scopes' => ['work.read'], 'allowed_ips' => ['196.25.1.0/24']])->assertCreated()->json('data');
    expect($made['allowed_ips'])->toBe(['196.25.1.0/24']);
    $this->serverVariables = ['REMOTE_ADDR' => '41.0.0.9'];
    partner($this, $made['key'], 'GET', 'jobs')->assertForbidden()->assertJsonPath('type', fn (string $t) => str_ends_with($t, 'address-not-allowed'));
    $this->serverVariables = ['REMOTE_ADDR' => '196.25.1.77'];
    partner($this, $made['key'], 'GET', 'jobs')->assertOk();
    $this->serverVariables = [];
});

it('limits each key to 300 requests a minute', function (): void {
    $made = makeKey(['work.read']);
    for ($i = 0; $i < ApiKeys::PER_MINUTE; $i++) {
        RateLimiter::hit('api-key:'.hash('sha256', $made['key']), 60);
    }
    partner($this, $made['key'], 'GET', 'jobs')->assertStatus(429)->assertHeader('Retry-After');
});

it('acts with its maker\'s permissions and stops when they leave', function (): void {
    $made = makeKey(['work.read']);
    $membership = $this->ws->within(fn () => DB::table('memberships')->where('user_id', $this->admin->id)->value('id'));
    actAs($this->ws, $this->ws->owner);
    api('DELETE', "people/{$membership}")->assertSuccessful();
    partner($this, $made['key'], 'GET', 'jobs')->assertForbidden()->assertJsonPath('type', fn (string $t) => str_ends_with($t, 'key-owner-left'));
});

it('only lets owners and admins manage keys and webhooks', function (): void {
    actAs($this->ws, $this->staff);
    api('GET', 'developers', ['company_id' => $this->ekasi])->assertForbidden();
    api('POST', 'developers/keys', ['company_id' => $this->ekasi, 'name' => 'Mine', 'scopes' => ['work.read']])->assertForbidden();
    actAs($this->ws, $this->admin);
    api('POST', 'developers/keys', ['company_id' => $this->ekasi, 'name' => 'Bad', 'scopes' => ['payroll.everything']])->assertUnprocessable();
    api('POST', 'developers/keys', ['company_id' => $this->ekasi, 'name' => 'Bad', 'scopes' => ['developers.me']])->assertUnprocessable();
});

it('checks webhook addresses, rotates secrets with a day of overlap, tests, pauses and resends', function (): void {
    api('POST', 'developers/webhooks', ['company_id' => $this->ekasi, 'url' => 'http://erp.partner.example/uwh', 'events' => ['job.created']])->assertUnprocessable();
    api('POST', 'developers/webhooks', ['company_id' => $this->ekasi, 'url' => 'https://intranet.partner.example/uwh', 'events' => ['job.created']])->assertUnprocessable();
    $hook = api('POST', 'developers/webhooks', ['company_id' => $this->ekasi, 'url' => 'https://erp.partner.example/uwh', 'events' => ['job.created']])->assertCreated()->json('data');

    Http::fake(['https://erp.partner.example/*' => Http::sequence()->push(['ok' => true])->push('down', 500)->push(['ok' => true])]);
    $ping = api('POST', "developers/webhooks/{$hook['id']}/test")->assertOk()->json('data');
    expect($ping)->toMatchArray(['event' => 'ping', 'status' => 'delivered']);

    $rotated = api('POST', "developers/webhooks/{$hook['id']}/secret")->assertOk()->json('data');
    expect($rotated['secret'])->not->toBe($hook['secret'])->and($rotated['old_secret_until'])->not->toBeNull();
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Signed twice'])->assertCreated();
    Http::assertSent(fn (HttpRequest $r): bool => ($r->header('Uwh-Event-Type')[0] ?? '') === 'job.created' && substr_count($r->header('Uwh-Signature')[0], 'v1=') === 2);
    $failed = $this->ws->within(fn () => EventDelivery::query()->where('event', 'job.created')->first());
    expect($failed?->status)->toBe('pending');
    api('POST', "developers/deliveries/{$failed?->id}/resend")->assertOk()->assertJsonPath('data.status', 'delivered');

    // Twenty failures in a row pause it; turning it back on clears that.
    $this->ws->within(fn () => DB::table('webhook_endpoints')->where('id', $hook['id'])->update(['failures' => Webhooks::PAUSE_AFTER - 1]));
    Http::fake(['https://erp.partner.example/*' => Http::response('down', 503)]);
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Falls over'])->assertCreated();
    $paused = collect(api('GET', 'developers', ['company_id' => $this->ekasi])->json('data.webhooks'))->firstWhere('id', $hook['id']);
    expect($paused['active'])->toBeFalse()->and($paused['paused_reason'])->toContain('Paused');
    api('PATCH', "developers/webhooks/{$hook['id']}", ['active' => true])->assertOk()->assertJsonPath('data.failures', 0);
});

it('keeps keys and webhooks inside their own workspace', function (): void {
    $made = makeKey(['work.read']);
    $hook = api('POST', 'developers/webhooks', ['company_id' => $this->ekasi, 'url' => 'https://erp.partner.example/uwh', 'events' => ['job.created']])->assertCreated()->json('data');

    $other = Workspace::create('Other Group', ['Other Co']);
    $otherAdmin = $other->addMember('company_admin', 'Other Co');
    actAs($other, $otherAdmin);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    api('PUT', 'companies/'.$other->companyId('Other Co').'/modules/developers', ['on' => true])->assertOk();
    expect(api('GET', 'developers', ['company_id' => $other->companyId('Other Co')])->assertOk()->json('data.keys'))->toBe([]);
    api('POST', "developers/keys/{$made['id']}/revoke")->assertNotFound();
    api('GET', "developers/webhooks/{$hook['id']}/deliveries")->assertNotFound();
    expect($other->within(fn () => ApiKey::query()->count()))->toBe(0);
    // The first workspace's key doesn't sign in here.
    partner($this, $made['key'], 'GET', 'jobs')->assertUnauthorized();
});
