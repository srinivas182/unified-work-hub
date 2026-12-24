<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Events\CustomerAdded;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\ControlPlane\Models\FinderEntry;
use App\Modules\ControlPlane\Notifications\YourWorkspaces;
use App\Support\Security\RequestSignature;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Notification::fake();
    $this->published = [];
    $this->app->instance(EdgeRoutePublisher::class, new class($this) implements EdgeRoutePublisher
    {
        public function __construct(private $test) {}

        public function put(string $host, array $route): void
        {
            $this->test->published[$host] = $route;
        }

        public function delete(string $host): void
        {
            unset($this->test->published[$host]);
        }
    });

    $this->cellKey = 'za-1';
    $this->secret = Str::random(64);
    Cell::create(['key' => 'za-1', 'region' => 'za', 'origin_url' => 'https://za-1.example', 'signing_key' => $this->secret]);
    Cell::create(['key' => 'za-2', 'region' => 'za', 'origin_url' => 'https://za-2.example', 'signing_key' => 'other-cell-secret']);
    $this->group = (string) Str::uuid7();
});

/** A signed internal PUT, as a cell sends it. */
function signedPut(string $path, array $body, string $keyId, string $secret): TestResponse
{
    $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $headers = RequestSignature::headers($keyId, $secret, 'PUT', $path, $json);

    return test()->call('PUT', 'http://control.uwh.test'.$path, [], [], [],
        collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()
            + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        $json);
}

function groupBody(array $hosts = ['gatsheni.uwh.test']): array
{
    return ['slug' => 'gatsheni', 'status' => 'trial', 'hosts' => array_map(fn ($h) => ['host' => $h, 'is_primary' => $h === 'gatsheni.uwh.test'], $hosts)];
}

it('records a group reported by its cell and publishes its routes to the edge', function (): void {
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(['gatsheni.uwh.test', 'work.gatsheni.co.za']), $this->cellKey, $this->secret)
        ->assertOk();

    expect(DirectoryHost::query()->pluck('host')->sort()->values()->all())->toBe(['gatsheni.uwh.test', 'work.gatsheni.co.za'])
        ->and($this->published['work.gatsheni.co.za'])->toBe(['cell' => 'za-1', 'group' => $this->group]);

    // Removing a web address removes its route.
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), $this->cellKey, $this->secret)->assertOk();
    expect($this->published)->toHaveKeys(['gatsheni.uwh.test'])->not->toHaveKey('work.gatsheni.co.za');
});

it('rejects unsigned, wrongly signed, stale and replayed requests', function (): void {
    $path = "/internal/v1/directory/groups/{$this->group}";

    $this->putJson('http://control.uwh.test'.$path, groupBody())->assertUnauthorized();
    signedPut($path, groupBody(), $this->cellKey, 'wrong-secret')->assertUnauthorized();
    signedPut($path, groupBody(), 'zz-9', $this->secret)->assertUnauthorized();

    // Replay: the exact same signed request twice.
    $json = json_encode(groupBody(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $headers = collect(RequestSignature::headers($this->cellKey, $this->secret, 'PUT', $path, $json))
        ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    $this->call('PUT', 'http://control.uwh.test'.$path, [], [], [], $headers, $json)->assertOk();
    $this->call('PUT', 'http://control.uwh.test'.$path, [], [], [], $headers, $json)->assertUnauthorized();

    // Stale.
    $old = collect(RequestSignature::headers($this->cellKey, $this->secret, 'PUT', $path, $json, time() - 600))
        ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    $this->call('PUT', 'http://control.uwh.test'.$path, [], [], [], $old, $json)->assertUnauthorized();
});

it('lets only the hosting cell update a group, and never takes another group’s address', function (): void {
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), $this->cellKey, $this->secret)->assertOk();

    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), 'za-2', 'other-cell-secret')->assertStatus(409);

    $other = (string) Str::uuid7();
    signedPut("/internal/v1/directory/groups/{$other}", ['slug' => 'other', 'status' => 'trial', 'hosts' => [['host' => 'gatsheni.uwh.test', 'is_primary' => true]]], 'za-2', 'other-cell-secret')
        ->assertStatus(409)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/host-taken');
});

it('stores only keyed hashes for the workspace finder', function (): void {
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), $this->cellKey, $this->secret)->assertOk();
    signedPut("/internal/v1/directory/groups/{$this->group}/people", ['add' => ['Muzi@Example.co.za', '082 123 4567'], 'remove' => []], $this->cellKey, $this->secret)->assertOk();

    $hashes = FinderEntry::query()->pluck('identifier_hash')->all();
    expect($hashes)->toHaveCount(2);
    foreach ($hashes as $hash) {
        expect($hash)->toMatch('/^[0-9a-f]{64}$/')->not->toContain('muzi');
    }
});

it('emails the person their workspaces, and answers the same way when there are none', function (): void {
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), $this->cellKey, $this->secret)->assertOk();
    signedPut("/internal/v1/directory/groups/{$this->group}/people", ['add' => ['muzi@example.co.za'], 'remove' => []], $this->cellKey, $this->secret);

    $shared = 'http://app.uwh.test/api/v1/workspaces/find';
    $this->postJson($shared, ['identifier' => 'MUZI@example.co.za'])->assertStatus(202)->assertExactJson(['status' => 'check_email']);
    $this->postJson($shared, ['identifier' => 'nobody@example.co.za'])->assertStatus(202)->assertExactJson(['status' => 'check_email']);

    Notification::assertSentTimes(YourWorkspaces::class, 1);
    Notification::assertSentTo(new AnonymousNotifiable, YourWorkspaces::class,
        fn (YourWorkspaces $n, $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'muzi@example.co.za'
            && str_contains(implode(' ', $n->toMail($to)->introLines), 'gatsheni.uwh.test'));
});

it('does not serve cell endpoints on the control plane', function (): void {
    $this->postJson('http://gatsheni.uwh.test/api/v1/auth/sign-in', ['identifier' => 'a@b.co', 'password' => 'x'])->assertNotFound();
});

it('tells HQ once about a workspace it hasn’t seen before (Sprint 29B)', function (): void {
    Event::fake([CustomerAdded::class]);
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), $this->cellKey, $this->secret)->assertOk();
    signedPut("/internal/v1/directory/groups/{$this->group}", groupBody(), $this->cellKey, $this->secret)->assertOk();

    Event::assertDispatchedTimes(CustomerAdded::class, 1);
    Event::assertDispatched(CustomerAdded::class, fn (CustomerAdded $e): bool => $e->groupId === $this->group);
});
