<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Contracts\Safeguards;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Services\CellPlacement;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Security\RequestSignature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 48A (ADR-0139): POPIA hosting safeguards in place before real personal information.
 */
beforeEach(function (): void {
    $this->edgePuts = [];
    $test = $this;
    $this->app->instance(EdgeRoutePublisher::class, new class($test) implements EdgeRoutePublisher
    {
        public function __construct(private object $test) {}

        public function put(string $host, array $route): void
        {
            $this->test->edgePuts[$host] = $route;
        }

        public function delete(string $host): void {}
    });
    $this->fra = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->group = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $this->fra->id, 'slug' => 'gatsheni', 'status' => 'active', 'name' => 'Gatsheni Holdings', 'companies' => 3]);
    $this->cellCalls = [];
    Http::fake(['za-1.example/*' => function (Request $r) {
        $this->cellCalls[] = $r;

        return Http::response(['stage' => 'ready']);
    }]);
    $this->guardOffset = -1;
});

function guardStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->guardOffset % 3])])->assertOk();

    return $staff;
}

function guardHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('lists what a cell outside South Africa needs, and keeps real information out until all of it is confirmed', function (): void {
    guardStaff('owner');
    $list = guardHq('GET', "cells/{$this->fra->id}/safeguards")->assertOk()->json('data');
    expect($list)->toMatchArray(['cell' => 'za-1', 'in_country' => false, 'complete' => false, 'done' => 0, 'total' => 6])
        ->and(array_column($list['items'], 'key'))->toContain('cross_border_basis', 'customer_told', 'operator_agreement');

    // Not yet: HQ is told exactly what's missing, and the cell isn't called.
    $refused = guardHq('PUT', "customers/{$this->group}/stage", ['stage' => 'ready'])->assertStatus(409);
    expect($refused->json('missing'))->toHaveCount(6)->and($this->cellCalls)->toBe([]);

    foreach (array_column($list['items'], 'key') as $key) {
        guardHq('PUT', "cells/{$this->fra->id}/safeguards/{$key}", ['note' => "Signed copy in Drive → Legal → {$key}"])->assertOk();
    }
    expect(guardHq('GET', "cells/{$this->fra->id}/safeguards")->json('data.complete'))->toBeTrue()
        ->and(guardHq('GET', 'cells')->json('data.0'))->toMatchArray(['safeguards_complete' => true, 'in_country' => false]);

    guardHq('PUT', "customers/{$this->group}/stage", ['stage' => 'ready'])->assertOk();
    expect($this->cellCalls)->toHaveCount(1)
        ->and($this->cellCalls[0]->url())->toBe("https://za-1.example/internal/v1/groups/{$this->group}/stage")
        ->and($this->cellCalls[0]['stage'])->toBe('ready')
        ->and($this->cellCalls[0]->hasHeader('X-UWH-Signature'))->toBeTrue()
        ->and(DirectoryGroup::query()->find($this->group)?->stage)->toBe('ready')
        ->and(guardHq('GET', "customers/{$this->group}")->json('data.stage'))->toBe('ready')
        ->and(HqAuditEvent::query()->where('action', 'hq.cell.safeguard_confirmed')->count())->toBe(6)
        ->and(HqAuditEvent::query()->where('action', 'hq.customer.stage_changed')->exists())->toBeTrue();

    // Taking one back closes the door again.
    guardHq('DELETE', "cells/{$this->fra->id}/safeguards/encryption")->assertOk();
    guardHq('PUT', "customers/{$this->group}/stage", ['stage' => 'live'])->assertStatus(409);
});

it('needs fewer safeguards in a South African region, and only owners and admins confirm them', function (): void {
    $jnb = Cell::create(['key' => 'za-2', 'region' => 'jnb1', 'origin_url' => 'https://za-2.example', 'signing_key' => Str::random(64)]);
    guardStaff('support');
    expect(guardHq('GET', "cells/{$jnb->id}/safeguards")->assertOk()->json('data'))->toMatchArray(['in_country' => true, 'total' => 4]);
    guardHq('PUT', "cells/{$jnb->id}/safeguards/encryption", ['note' => 'Managed database encryption'])->assertForbidden();
    guardHq('PUT', "customers/{$this->group}/stage", ['stage' => 'ready'])->assertForbidden();

    guardStaff('admin');
    guardHq('PUT', "cells/{$jnb->id}/safeguards/cross_border_basis", ['note' => 'Not needed here'])->assertStatus(422);
    guardHq('PUT', "cells/{$jnb->id}/safeguards/encryption", ['note' => 'ok'])->assertStatus(422); // a note of the evidence is needed
});

it('sends sign-ups only to cells with every safeguard once that rule is on', function (): void {
    $jnb = Cell::create(['key' => 'za-2', 'region' => 'jnb1', 'origin_url' => 'https://za-2.example', 'signing_key' => Str::random(64)]);
    // Without the rule, the cell with most room wins.
    expect(app(CellPlacement::class)->refresh())->toBe('za-2');

    config(['uwh.cells.require_safeguards' => true]);
    expect(app(CellPlacement::class)->refresh())->toBeNull();
    $safeguards = app(Safeguards::class);
    foreach (array_column($safeguards->checklist($this->fra->id)['items'], 'key') as $key) {
        $safeguards->confirm($this->fra->id, $key, 'Evidence filed', 'Muzi');
    }
    // za-2 has more room but isn't safeguarded yet, so za-1 takes the sign-ups.
    expect(app(CellPlacement::class)->refresh())->toBe('za-1')->and($this->edgePuts['signup:cell']['cell'])->toBe('za-1');
});

/* Sprint 49A (ADR-0141): the owner's "We're live" reaches HQ's pilot board. */
function liveSignedPut(string $path, string $keyId, string $secret): TestResponse
{
    $headers = RequestSignature::headers($keyId, $secret, 'PUT', $path, '[]');

    return test()->call('PUT', 'http://control.uwh.test'.$path, [], [], [],
        collect($headers)->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all()
            + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '[]');
}

it('takes a go-live report only from the workspace’s own cell, and only once HQ marked it ready', function (): void {
    $path = "/internal/v1/directory/groups/{$this->group}/live";
    DirectoryGroup::query()->whereKey($this->group)->update(['stage' => 'setup']);
    liveSignedPut($path, 'za-1', $this->fra->signing_key)->assertStatus(409);

    DirectoryGroup::query()->whereKey($this->group)->update(['stage' => 'ready']);
    $other = Cell::create(['key' => 'za-2', 'region' => 'jnb1', 'origin_url' => 'https://za-2.example', 'signing_key' => Str::random(64)]);
    liveSignedPut($path, 'za-2', $other->signing_key)->assertStatus(409);
    liveSignedPut($path, 'za-1', 'not-the-key')->assertUnauthorized();

    liveSignedPut($path, 'za-1', $this->fra->signing_key)->assertOk();
    $group = DirectoryGroup::query()->findOrFail($this->group);
    expect($group->stage)->toBe('live')->and($group->went_live_at)->not->toBeNull();
    $first = $group->went_live_at;
    liveSignedPut($path, 'za-1', $this->fra->signing_key)->assertOk();
    expect(DirectoryGroup::query()->findOrFail($this->group)->went_live_at?->equalTo($first))->toBeTrue();
});
