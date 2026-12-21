<?php

declare(strict_types=1);

use App\Modules\Organisation\Jobs\SyncGroupToDirectory;
use App\Support\Security\RequestSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->id = $this->ws->companyId('Ekasi iT Solutions');
    $this->origin = 'http://'.$this->ws->host();
    $this->cpStatus = 'pending';
    $this->cpDown = false;

    // The control plane, as the cell sees it.
    Http::fake([
        'control.uwh.test/internal/v1/custom-hostnames/*' => fn () => Http::response([
            'status' => $this->cpStatus, 'provider_id' => 'cf-123', 'dns_records' => [], 'failure_reason' => null,
        ]),
        'control.uwh.test/internal/v1/custom-hostnames' => fn () => $this->cpDown ? Http::response(['title' => 'x'], 500) : Http::response([
            'status' => 'pending', 'provider_id' => 'cf-123', 'failure_reason' => null,
            'dns_records' => [
                ['type' => 'CNAME', 'name' => 'work.ekasi.co.za', 'value' => 'customers.uwh.test', 'purpose' => 'routing'],
                ['type' => 'TXT', 'name' => '_cf-custom-hostname.work.ekasi.co.za', 'value' => 'abc', 'purpose' => 'ownership'],
            ],
        ], 201),
    ]);
    signInWeb($this->ws, (string) $this->ws->owner->email)->assertOk();
});

function addDomain(string $host): TestResponse
{
    $ws = test()->ws;

    return test()->withHeader('Origin', 'http://'.$ws->host())->postJson($ws->url('companies/'.test()->id.'/domains'), ['host' => $host]);
}

it('adds a domain and shows the DNS records to set up', function (): void {
    addDomain('https://Work.Ekasi.co.za/')
        ->assertCreated()
        ->assertJsonPath('data.host', 'work.ekasi.co.za')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.dns_records.0.type', 'CNAME')
        ->assertJsonPath('data.dns_records.1.purpose', 'ownership');

    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/internal/v1/custom-hostnames')
        && $r['host'] === 'work.ekasi.co.za' && $r['group_id'] === $this->ws->group->id
        && $r->hasHeader(RequestSignature::HEADER_SIGNATURE));
});

it('does not route a domain until it is active', function (): void {
    $id = addDomain('work.ekasi.co.za')->json('data.id');
    $this->getJson('http://work.ekasi.co.za/api/v1/workspace')->assertNotFound();

    Queue::fake();
    $this->cpStatus = 'active';
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url("domains/{$id}/check"))
        ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.is_primary', true);

    $this->getJson('http://work.ekasi.co.za/api/v1/workspace')
        ->assertOk()->assertJsonPath('data.company.name', 'Ekasi iT Solutions');
    Queue::assertPushed(SyncGroupToDirectory::class);
});

it('refuses our own addresses, bad names and domains already in use', function (string $host): void {
    addDomain($host)->assertUnprocessable()->assertJsonStructure(['errors' => ['host']]);
})->with([
    'platform address' => ['someone.uwh.test'],
    'platform domain' => ['uwh.test'],
    'not a domain' => ['work ekasi'],
    'ip address' => ['10.0.0.1'],
    'already used' => fn () => test()->ws->companyHost('Gatsheni Holdings'),
]);

it('explains when the domain service is unreachable', function (): void {
    $this->cpDown = true;

    addDomain('work.ekasi.co.za')->assertStatus(503)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/unavailable');
});

it('removes a custom domain but never the free address', function (): void {
    $id = addDomain('work.ekasi.co.za')->json('data.id');

    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url("domains/{$id}"))->assertOk();
    Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE' && str_ends_with($r->url(), '/custom-hostnames/work.ekasi.co.za'));

    $free = collect($this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))->json('data'))
        ->firstWhere('id', $this->id)['addresses'][0]['id'];
    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url("domains/{$free}"))->assertStatus(409);
});
