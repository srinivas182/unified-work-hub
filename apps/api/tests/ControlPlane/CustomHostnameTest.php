<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\CustomHostnameProvider;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\CustomHostname;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Services\CloudflareCustomHostnames;
use App\Support\Security\RequestSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->secret = Str::random(64);
    $cell = Cell::create(['key' => 'za-1', 'region' => 'za', 'origin_url' => 'https://za-1.example', 'signing_key' => $this->secret]);
    Cell::create(['key' => 'za-2', 'region' => 'za', 'origin_url' => 'https://za-2.example', 'signing_key' => 'other-secret']);
    $this->group = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $cell->id, 'slug' => 'gatsheni', 'status' => 'trial']);

    $this->app->instance(CustomHostnameProvider::class, new CloudflareCustomHostnames('zone-1', 'cf-token'));
    $this->cf = ['status' => 'pending', 'ssl' => 'pending_validation'];
    Http::fake(['api.cloudflare.com/*' => fn (Request $r) => match ($r->method()) {
        'DELETE' => Http::response(['success' => true]),
        default => Http::response(['success' => true, 'result' => [
            'id' => 'cf-host-1',
            'hostname' => 'work.ekasi.co.za',
            'status' => $this->cf['status'],
            'ssl' => ['status' => $this->cf['ssl'], 'validation_errors' => []],
            'ownership_verification' => ['type' => 'txt', 'name' => '_cf-custom-hostname.work.ekasi.co.za', 'value' => 'owner-123'],
        ]]),
    }]);
});

function signedCall(string $method, string $path, ?array $body, string $keyId, string $secret): TestResponse
{
    $json = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $server = collect(RequestSignature::headers($keyId, $secret, $method, $path, $json))
        ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()
        + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    return test()->call($method, 'http://control.uwh.test'.$path, [], [], [], $server, $json);
}

it('registers the domain with Cloudflare and returns the records to add', function (): void {
    signedCall('POST', '/internal/v1/custom-hostnames', ['host' => 'work.ekasi.co.za', 'group_id' => $this->group], 'za-1', $this->secret)
        ->assertCreated()
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('provider_id', 'cf-host-1')
        ->assertJsonPath('dns_records.0', ['type' => 'CNAME', 'name' => 'work.ekasi.co.za', 'value' => 'customers.uwh.test', 'purpose' => 'routing'])
        ->assertJsonPath('dns_records.1.value', 'owner-123');

    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
        && $r->url() === 'https://api.cloudflare.com/client/v4/zones/zone-1/custom_hostnames'
        && $r['hostname'] === 'work.ekasi.co.za' && $r['ssl']['method'] === 'http'
        && $r->hasHeader('Authorization', 'Bearer cf-token'));
});

it('reports active only when the hostname and its certificate are both active', function (): void {
    signedCall('POST', '/internal/v1/custom-hostnames', ['host' => 'work.ekasi.co.za', 'group_id' => $this->group], 'za-1', $this->secret);

    $this->cf = ['status' => 'active', 'ssl' => 'pending_validation'];
    signedCall('GET', '/internal/v1/custom-hostnames/work.ekasi.co.za', null, 'za-1', $this->secret)->assertJsonPath('status', 'pending');

    $this->cf = ['status' => 'active', 'ssl' => 'active'];
    signedCall('GET', '/internal/v1/custom-hostnames/work.ekasi.co.za', null, 'za-1', $this->secret)->assertJsonPath('status', 'active');
});

it('lets only the hosting cell manage a group’s domains', function (): void {
    signedCall('POST', '/internal/v1/custom-hostnames', ['host' => 'work.ekasi.co.za', 'group_id' => $this->group], 'za-2', 'other-secret')
        ->assertStatus(409);
    Http::assertNothingSent();
});

it('never gives one workspace’s domain to another', function (): void {
    signedCall('POST', '/internal/v1/custom-hostnames', ['host' => 'work.ekasi.co.za', 'group_id' => $this->group], 'za-1', $this->secret)->assertCreated();

    $other = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $other, 'cell_id' => Cell::query()->where('key', 'za-1')->value('id'), 'slug' => 'other', 'status' => 'trial']);
    signedCall('POST', '/internal/v1/custom-hostnames', ['host' => 'work.ekasi.co.za', 'group_id' => $other], 'za-1', $this->secret)
        ->assertStatus(409)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/host-taken');
});

it('removes the domain from Cloudflare', function (): void {
    signedCall('POST', '/internal/v1/custom-hostnames', ['host' => 'work.ekasi.co.za', 'group_id' => $this->group], 'za-1', $this->secret);

    signedCall('DELETE', '/internal/v1/custom-hostnames/work.ekasi.co.za', null, 'za-1', $this->secret)->assertOk();

    expect(CustomHostname::query()->count())->toBe(0);
    Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE' && str_ends_with($r->url(), '/custom_hostnames/cf-host-1'));
});

it('rejects unsigned requests', function (): void {
    $this->postJson('http://control.uwh.test/internal/v1/custom-hostnames', ['host' => 'a.example.com', 'group_id' => $this->group])->assertUnauthorized();
});
