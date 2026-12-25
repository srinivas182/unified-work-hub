<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Services\CellPlacement;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Services\PlatformSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 47A-1 (ADR-0133): an enterprise cell in one step. Done-when:
 * "enterprise cell created on demand".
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
    $shared = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->group = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $shared->id, 'slug' => 'mzansi-bank', 'status' => 'active', 'name' => 'Mzansi Bank', 'companies' => 4]);
    $this->dispatched = [];
    Http::fake([
        'api.github.com/*' => function (Request $r) {
            $this->dispatched[] = $r;

            return Http::response(null, 204);
        },
        'za-1.example/*' => Http::response(['status' => 'ok']),
    ]);
    $this->cellsOffset = -1;
});

function cellsStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    $offsets = [0, 1, -1];
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, $offsets[++test()->cellsOffset % 3])])->assertOk();

    return $staff;
}

function cellsHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

function pipeline(string $cell, string $ticket, string $what, array $body = []): TestResponse
{
    test()->flushHeaders();

    return test()->withHeader('Authorization', "Bearer {$ticket}")->postJson("http://app.uwh.test/api/v1/provisioning/cells/{$cell}/{$what}", $body);
}

function githubKeys(): void
{
    foreach (['provisioning.github_repo' => 'gatsheni/unified-work-hub', 'provisioning.github_token' => 'github_pat_test'] as $k => $v) {
        PlatformSetting::query()->create(['key' => $k, 'value' => $v]);
    }
}

it('builds an enterprise cell in one step: HQ asks, the pipeline reports each step, and the cell goes live', function (): void {
    githubKeys();
    cellsStaff('owner');
    $made = cellsHq('POST', 'cells', ['group_id' => $this->group, 'region' => 'fra1', 'size' => 'medium'])->assertCreated()->json('data');
    expect($made['started'])->toBeTrue()
        ->and($made['cell'])->toMatchArray(['key' => 'za-e1', 'kind' => 'enterprise', 'status' => 'provisioning', 'accepts_new_groups' => false, 'dedicated_group_id' => $this->group, 'progress' => 0]);

    $call = $this->dispatched[0];
    expect($call->url())->toBe('https://api.github.com/repos/gatsheni/unified-work-hub/actions/workflows/cell-provision.yml/dispatches')
        ->and($call['ref'])->toBe('main')
        ->and($call['inputs'])->toMatchArray(['cell_key' => 'za-e1', 'size' => 'medium', 'origin_url' => 'https://za-e1.cells.uwh.test']);
    $ticket = (string) $call['inputs']['ticket'];

    // Asking again for the same customer is refused while one is being built.
    cellsHq('POST', 'cells', ['group_id' => $this->group, 'region' => 'fra1', 'size' => 'small'])->assertStatus(409);

    pipeline('za-e1', 'cpt_wrong', 'steps', ['step' => 'infrastructure', 'status' => 'done'])->assertUnauthorized();
    pipeline('za-e9', $ticket, 'steps', ['step' => 'infrastructure', 'status' => 'done'])->assertUnauthorized();
    pipeline('za-e1', $ticket, 'steps', ['step' => 'infrastructure', 'status' => 'done'])->assertOk()->assertJsonPath('data.progress', 20);
    $key = pipeline('za-e1', $ticket, 'secret')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data.signing_key');
    expect($key)->toBe(Cell::query()->where('key', 'za-e1')->firstOrFail()->signing_key);
    pipeline('za-e1', $ticket, 'secret')->assertStatus(409);

    pipeline('za-e1', $ticket, 'steps', ['step' => 'health', 'status' => 'done'])->assertStatus(409); // steps missing
    foreach (['secrets', 'deploy', 'migrate'] as $step) {
        pipeline('za-e1', $ticket, 'steps', ['step' => $step, 'status' => 'done', 'detail' => '<b>ok</b>'])->assertOk();
    }
    pipeline('za-e1', $ticket, 'steps', ['step' => 'health', 'status' => 'done'])->assertOk()->assertJsonPath('data.status', 'active');

    $cell = Cell::query()->where('key', 'za-e1')->firstOrFail();
    expect($cell->ready_at)->not->toBeNull()
        ->and($cell->provision_ticket_hash)->toBeNull()
        ->and($cell->steps[1]['detail'])->toBe('ok')
        ->and($this->edgePuts['cell:za-e1'])->toBe(['cell' => 'za-e1', 'group' => $this->group, 'origin' => 'https://za-e1.cells.uwh.test'])
        ->and(HqAuditEvent::query()->where('action', 'hq.cell.ready')->exists())->toBeTrue();
    // The ticket is spent once the cell is live.
    pipeline('za-e1', $ticket, 'steps', ['step' => 'health', 'status' => 'done'])->assertUnauthorized();

    $list = collect(cellsHq('GET', 'cells')->assertOk()->json('data'))->keyBy('key');
    expect($list['za-1']['customers'])->toBe(1)->and($list['za-e1']['progress'])->toBe(100);
});

it('waits for the GitHub key, and starts again with a new ticket and key after a failure', function (): void {
    cellsStaff('admin');
    $made = cellsHq('POST', 'cells', ['group_id' => null, 'region' => 'fra1', 'size' => 'small'])->assertCreated()->json('data');
    expect($made['started'])->toBeFalse()->and($made['message'])->toContain('Platform keys')->and($this->dispatched)->toBe([])
        ->and($made['cell'])->toMatchArray(['key' => 'za-2', 'kind' => 'shared']); // no customer: another shared cell

    githubKeys();
    cellsHq('POST', "cells/{$made['cell']['id']}/retry")->assertOk()->assertJsonPath('data.started', true);
    $first = (string) $this->dispatched[0]['inputs']['ticket'];
    pipeline('za-2', $first, 'secret')->assertOk();
    pipeline('za-2', $first, 'steps', ['step' => 'deploy', 'status' => 'failed', 'detail' => 'Rollout timed out'])->assertOk()->assertJsonPath('data.status', 'failed');
    pipeline('za-2', $first, 'steps', ['step' => 'deploy', 'status' => 'done'])->assertUnauthorized();
    $oldKey = Cell::query()->where('key', 'za-2')->firstOrFail()->signing_key;

    cellsHq('POST', "cells/{$made['cell']['id']}/retry")->assertOk();
    $second = (string) $this->dispatched[1]['inputs']['ticket'];
    expect($second)->not->toBe($first);
    pipeline('za-2', $first, 'secret')->assertUnauthorized();
    expect(pipeline('za-2', $second, 'secret')->assertOk()->json('data.signing_key'))->not->toBe($oldKey);
});

it('lets only admins and owners build cells, checks the choices, and keeps the GitHub token off the cells', function (): void {
    githubKeys();
    cellsStaff('support');
    cellsHq('GET', 'cells')->assertOk()->assertJsonPath('sizes.0.key', 'small');
    cellsHq('POST', 'cells', ['region' => 'fra1', 'size' => 'small'])->assertForbidden();
    cellsStaff('owner');
    cellsHq('POST', 'cells', ['region' => 'mars1', 'size' => 'small'])->assertStatus(422);
    cellsHq('POST', 'cells', ['group_id' => (string) Str::uuid7(), 'region' => 'fra1', 'size' => 'small'])->assertNotFound();

    expect(app(PlatformSettings::class)->feed())->not->toHaveKey('provisioning.github_token')->not->toHaveKey('provisioning.github_repo');
});

it('sends new sign-ups to the open shared cell with most room, closes a cell at 90%, and warns HQ (Sprint 47A-3)', function (): void {
    config(['uwh.cells.capacity_groups' => 10]);
    $za1 = Cell::query()->where('key', 'za-1')->firstOrFail();
    $za2 = Cell::create(['key' => 'za-2', 'region' => 'fra1', 'origin_url' => 'https://za-2.example', 'signing_key' => Str::random(64)]);
    foreach (range(1, 7) as $i) {
        DirectoryGroup::create(['group_id' => (string) Str::uuid7(), 'cell_id' => $za1->id, 'slug' => "a{$i}", 'status' => 'active']);
    }
    $placement = app(CellPlacement::class);
    expect($placement->refresh())->toBe('za-2')
        ->and($this->edgePuts['signup:cell'])->toBe(['cell' => 'za-2', 'group' => '', 'origin' => 'https://za-2.example']);

    foreach (range(1, 9) as $i) {
        DirectoryGroup::create(['group_id' => (string) Str::uuid7(), 'cell_id' => $za2->id, 'slug' => "b{$i}", 'status' => 'active']);
    }
    expect($placement->refresh())->toBe('za-1') // za-2 is 90% full: closed
        ->and($za2->refresh()->accepts_new_groups)->toBeFalse();

    cellsStaff('owner');
    $cap = cellsHq('GET', 'cells')->assertOk()->json('capacity');
    expect($cap)->toMatchArray(['capacity' => 10, 'open' => 1, 'room' => 2, 'warn' => false]);
    $rows = collect(cellsHq('GET', 'cells')->json('data'))->keyBy('key');
    expect($rows['za-1']['full_percent'])->toBe(80)->and($rows['za-2']['full_percent'])->toBe(90);

    // Both full: nowhere open, and HQ is told to build another shared cell.
    DirectoryGroup::create(['group_id' => (string) Str::uuid7(), 'cell_id' => $za1->id, 'slug' => 'a9', 'status' => 'active']);
    expect($placement->refresh())->toBeNull();
    expect(cellsHq('GET', 'cells')->json('capacity'))->toMatchArray(['open' => 0, 'warn' => true]);
});
