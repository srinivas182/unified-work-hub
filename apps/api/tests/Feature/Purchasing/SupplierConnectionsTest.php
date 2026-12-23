<?php

declare(strict_types=1);

use App\Modules\Purchasing\Models\SupplierConnection;
use App\Modules\Purchasing\Models\WebhookDelivery;
use App\Modules\Purchasing\Notifications\ConnectionNews;
use App\Support\Mail\DocumentEmail;
use App\Support\Security\PublicHost;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 24D (ADR-0057): suppliers connect their own systems. The company
 * approves; the supplier sees the key once; the API answers only for that
 * supplier and company; updates to their system are signed and retried.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    PublicHost::resolveWith(fn (string $host): array => $host === 'intranet.builders.example' ? ['10.0.0.5'] : ['196.25.1.10']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->buyer = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    $this->juloAdmin = $this->ws->addMember('company_admin', 'Julocode');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->buyer);
    $this->supplier = api('POST', 'purchasing/suppliers', ['name' => 'Builders Warehouse', 'email' => 'orders@builders.example', 'company_ids' => [$this->ekasi, $this->julo]])->json('data');
    $link = api('POST', "purchasing/suppliers/{$this->supplier['id']}/link")->assertOk()->json('data.url');
    preg_match('#/s/([A-Za-z0-9]{48})#', (string) $link, $m);
    $this->token = $m[1];
});

afterEach(fn () => PublicHost::resolveWith(null));

function connPortal(object $t, string $method, string $path, array $body = []): TestResponse
{
    return $t->withHeader('Origin', $t->origin)->json($method, 'http://'.$t->ws->host().'/api/v1/supplier-links/'.$t->token.$path, $body);
}

function supplierApi(object $t, string $key, string $method, string $path, array $body = []): TestResponse
{
    return $t->withHeaders(['Authorization' => 'Bearer '.$key, 'Accept' => 'application/json'])->json($method, 'http://'.$t->ws->host().'/api/v1/supplier-api/'.$path, $body);
}

/** Requests, approves and reveals: the supplier's key and secret. */
function connected(object $t, ?string $url = 'https://erp.builders.example/uwh'): array
{
    $c = connPortal($t, 'POST', '/connections', ['company_id' => $t->ekasi, 'webhook_url' => $url, 'name' => 'Pieter'])->assertCreated()->json('data.connections.0');
    actAs($t->ws, $t->admin);
    api('POST', "purchasing/connections/{$c['id']}/approve")->assertOk();
    actAs($t->ws, $t->buyer);

    return connPortal($t, 'POST', "/connections/{$c['id']}/reveal")->assertOk()->json('data') + ['id' => $c['id']];
}

function connOrder(object $t, string $company): array
{
    $o = api('POST', 'purchasing/orders', ['company_id' => $company])->assertCreated()->json('data');
    api('PUT', "purchasing/orders/{$o['id']}", ['supplier_id' => $t->supplier['id'], 'lines' => [['description' => 'Cat6 cable', 'quantity_milli' => 2000, 'unit_price_minor' => 189900]]])->assertOk();

    return api('POST', "purchasing/orders/{$o['id']}/send", ['channel' => 'shared'])->assertOk()->json('data');
}

it('needs the company to approve, shows the key once, and never shows it to staff', function (): void {
    connPortal($this, 'POST', '/connections', ['company_id' => $this->ekasi, 'webhook_url' => 'http://erp.builders.example', 'name' => 'Pieter'])->assertUnprocessable();
    connPortal($this, 'POST', '/connections', ['company_id' => $this->ekasi, 'webhook_url' => 'https://intranet.builders.example/hook', 'name' => 'Pieter'])->assertUnprocessable();
    $c = connPortal($this, 'POST', '/connections', ['company_id' => $this->ekasi, 'webhook_url' => 'https://erp.builders.example/uwh', 'name' => 'Pieter'])->assertCreated()->json('data.connections.0');
    expect($c)->toMatchArray(['status' => 'requested', 'key_prefix' => null, 'company' => 'Ekasi iT Solutions']);
    Notification::assertSentTo($this->admin, ConnectionNews::class);
    connPortal($this, 'POST', "/connections/{$c['id']}/reveal")->assertStatus(410);

    api('GET', "purchasing/connections?company_id={$this->ekasi}")->assertOk(); // finance manages suppliers too
    actAs($this->ws, $this->thabo);
    api('GET', "purchasing/connections?company_id={$this->ekasi}")->assertForbidden();
    actAs($this->ws, $this->juloAdmin);
    api('POST', "purchasing/connections/{$c['id']}/approve")->assertNotFound();

    actAs($this->ws, $this->admin);
    $row = api('POST', "purchasing/connections/{$c['id']}/approve")->assertOk()->json('data');
    expect($row['status'])->toBe('active')->and($row['key_prefix'])->toStartWith('uwh_sk_')->and(json_encode($row))->not->toContain('whsec_');
    Mail::assertSent(DocumentEmail::class, fn (DocumentEmail $m) => $m->buttonLabel === 'Get my key' && str_contains((string) $m->url, '/s/'));

    expect(connPortal($this, 'GET', '/connections')->json('data.connections.0.key_waiting'))->toBeTrue();
    $keys = connPortal($this, 'POST', "/connections/{$c['id']}/reveal")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
    expect($keys['key'])->toStartWith($row['key_prefix'])->and($keys['secret'])->toStartWith('whsec_');
    connPortal($this, 'POST', "/connections/{$c['id']}/reveal")->assertStatus(410);
    expect(json_encode(api('GET', "purchasing/connections?company_id={$this->ekasi}")->json()))->not->toContain($keys['key'])->not->toContain($keys['secret']);
});

it('lets the supplier’s system read and answer only that company’s orders', function (): void {
    $keys = connected($this);
    $mine = connOrder($this, $this->ekasi);
    actAs($this->ws, $this->juloAdmin);
    $theirs = connOrder($this, $this->julo);

    supplierApi($this, $keys['key'], 'GET', 'me')->assertOk()->assertJsonPath('data.company_id', $this->ekasi);
    $orders = supplierApi($this, $keys['key'], 'GET', 'orders')->assertOk()->json('data');
    expect(array_column($orders, 'id'))->toBe([$mine['id']])->and($orders[0]['lines'][0]['description'])->toBe('Cat6 cable');
    supplierApi($this, $keys['key'], 'GET', "orders/{$theirs['id']}")->assertNotFound();

    supplierApi($this, $keys['key'], 'POST', "orders/{$mine['id']}/answer", ['accept' => true, 'promised_on' => '2027-01-20'])->assertOk()->assertJsonPath('data.answer', 'accepted');
    supplierApi($this, $keys['key'], 'POST', "orders/{$mine['id']}/messages", ['body' => 'Dispatched from Midrand'])->assertCreated();
    $file = UploadedFile::fake()->createWithContent('INV-1001.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    supplierApi($this, $keys['key'], 'POST', "orders/{$mine['id']}/invoice", ['file' => $file])->assertCreated()->assertJsonCount(1, 'data.invoices');

    // Wrong, made-up or another workspace's key: the same answer every time.
    $wrong = supplierApi($this, 'uwh_sk_'.str_repeat('x', 40), 'GET', 'orders')->assertUnauthorized()->json('detail');
    expect(supplierApi($this, 'nonsense', 'GET', 'orders')->assertUnauthorized()->json('detail'))->toBe($wrong);
    $other = Workspace::create('Other Group', ['Other Co']);
    $this->withHeaders(['Authorization' => 'Bearer '.$keys['key']])->getJson('http://'.$other->host().'/api/v1/supplier-api/orders')->assertUnauthorized();
});

it('sends signed updates, keeps the old secret signing for a day after a new key, and retries', function (): void {
    $this->down = false;
    Http::fake(fn () => $this->down ? Http::response('down', 503) : Http::response(['ok' => true]));
    $keys = connected($this);
    $o = connOrder($this, $this->ekasi);

    Http::assertSent(function (HttpRequest $r) use ($keys, $o): bool {
        if ($r->header('Uwh-Event-Type')[0] !== 'order.sent') {
            return false;
        }
        preg_match('/t=(\d+),v1=([a-f0-9]{64})/', $r->header('Uwh-Signature')[0], $m);
        $body = json_decode($r->body(), true);

        return hash_equals(hash_hmac('sha256', $m[1].'.'.$r->body(), $keys['secret']), $m[2])
            && $body['type'] === 'order.sent' && $body['data']['order']['id'] === $o['id'] && $r->header('Uwh-Event-Id')[0] === $body['id'];
    });

    $new = connPortal($this, 'POST', "/connections/{$keys['id']}/rotate")->assertOk()->json('data');
    supplierApi($this, $keys['key'], 'GET', 'me')->assertUnauthorized();
    supplierApi($this, $new['key'], 'GET', 'me')->assertOk();
    api('POST', "purchasing/orders/{$o['id']}/messages", ['body' => 'Please deliver before 10:00'])->assertSuccessful();
    Http::assertSent(fn (HttpRequest $r): bool => $r->header('Uwh-Event-Type')[0] === 'order.message' && substr_count($r->header('Uwh-Signature')[0], 'v1=') === 2);

    // Their system is down: the update waits with the reason, and can be sent again.
    $this->down = true;
    api('POST', "purchasing/orders/{$o['id']}/cancel", ['reason' => 'Found it in stock'])->assertOk();
    actAs($this->ws, $this->admin);
    $d = collect(api('GET', "purchasing/connections/{$keys['id']}/deliveries")->json('data'))->firstWhere('event', 'order.cancelled');
    expect($d)->toMatchArray(['status' => 'pending', 'last_code' => 503, 'last_error' => 'Their system answered 503.']);
    $this->down = false;
    api('POST', "purchasing/webhook-deliveries/{$d['id']}/resend")->assertStatus(202);
    expect(collect(api('GET', "purchasing/connections/{$keys['id']}/deliveries")->json('data'))->firstWhere('id', $d['id'])['status'])->toBe('delivered');
});

it('pauses after many failures and stops everything when paused or removed', function (): void {
    Http::fake(['erp.builders.example/*' => Http::response('nope', 500)]);
    $keys = connected($this);
    $this->ws->within(fn () => SupplierConnection::query()->whereKey($keys['id'])->update(['failures' => 19]));
    connOrder($this, $this->ekasi);
    actAs($this->ws, $this->admin);
    $row = api('GET', "purchasing/connections?company_id={$this->ekasi}")->json('data.0');
    expect($row['status'])->toBe('paused')->and($row['paused_reason'])->toContain('20 updates');
    supplierApi($this, $keys['key'], 'GET', 'orders')->assertUnauthorized();

    $count = $this->ws->within(fn () => WebhookDelivery::query()->count());
    actAs($this->ws, $this->buyer);
    connOrder($this, $this->ekasi);
    expect($this->ws->within(fn () => WebhookDelivery::query()->count()))->toBe($count);

    actAs($this->ws, $this->admin);
    api('PUT', "purchasing/connections/{$keys['id']}/status", ['status' => 'active'])->assertOk()->assertJsonPath('data.failures', 0);
    api('PUT', "purchasing/connections/{$keys['id']}/status", ['status' => 'revoked'])->assertOk();
    supplierApi($this, $keys['key'], 'GET', 'orders')->assertUnauthorized();
    expect(api('GET', "purchasing/connections?company_id={$this->ekasi}")->json('data'))->toBe([]);
    expect(connPortal($this, 'GET', '/connections')->json('data.connections'))->toBe([]);
});
