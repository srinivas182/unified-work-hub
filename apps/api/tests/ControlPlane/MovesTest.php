<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Events\CellReady;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\CellMove;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 47A-2 (ADR-0134): the control plane moves a workspace between
 * cells. The cells are faked here; their side is tested in GroupMoveTest.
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
    $this->from = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->to = Cell::create(['key' => 'za-e1', 'region' => 'fra1', 'origin_url' => 'https://za-e1.example', 'signing_key' => Str::random(64), 'kind' => 'enterprise', 'accepts_new_groups' => false]);
    $this->group = (string) Str::uuid7();
    $this->to->forceFill(['dedicated_group_id' => $this->group])->save();
    $this->otherCell = Cell::create(['key' => 'za-e2', 'region' => 'fra1', 'origin_url' => 'https://za-e2.example', 'signing_key' => Str::random(64), 'kind' => 'enterprise', 'accepts_new_groups' => false]);
    $this->otherCell->forceFill(['dedicated_group_id' => (string) Str::uuid7()])->save();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $this->from->id, 'slug' => 'mzansi-bank', 'status' => 'active', 'name' => 'Mzansi Bank', 'companies' => 2]);
    DirectoryHost::create(['host' => 'mzansi-bank.uwh.test', 'group_id' => $this->group, 'is_primary' => true]);
    DirectoryHost::create(['host' => 'retail.mzansibank.co.za', 'group_id' => $this->group, 'is_primary' => false]);

    $this->archive = (string) gzencode('{"group":"x"}');
    $this->calls = [];
    $this->importFails = false;
    Http::fake(function (Request $r) {
        $this->calls[] = parse_url($r->url(), PHP_URL_HOST).' '.preg_replace('#^.*/moves/[^/]+/#', '', $r->url()).($r['outcome'] ?? false ? ':'.$r['outcome'] : '');

        return match (true) {
            str_ends_with($r->url(), '/export') => Http::response(['data' => ['tables' => ['groups' => 1, 'companies' => 2, 'jobs' => 40], 'sha256' => hash('sha256', $this->archive), 'bytes' => strlen($this->archive)]]),
            str_ends_with($r->url(), '/archive') => Http::response($this->archive, 200, ['Content-Type' => 'application/gzip']),
            str_ends_with($r->url(), '/import') => $this->importFails
                ? Http::response(['detail' => 'Some sign-in details already belong to other accounts in the new cell.'], 409)
                : Http::response(['data' => ['tables' => ['groups' => 1, 'companies' => 2, 'jobs' => 40]]]),
            default => Http::response(['status' => 'ok']),
        };
    });
    $this->movesOffset = -1;
});

function movesStaff(string $role): void
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->movesOffset % 3])])->assertOk();
}

function movesHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('moves a workspace into its own cell: export, carry, import, switch every address, clear the old copy', function (): void {
    movesStaff('owner');
    $dest = movesHq('GET', "customers/{$this->group}/moves")->assertOk()->json('destinations');
    expect(array_column($dest, 'key'))->toBe(['za-e1']); // not za-1 (it's there) nor another customer's cell

    $move = movesHq('POST', "customers/{$this->group}/move", ['to_cell_id' => $this->to->id])->assertCreated()->json('data');

    expect($this->calls)->toBe(['za-1.example export', 'za-1.example archive', 'za-e1.example import', 'za-1.example finish:moved'])
        ->and(DirectoryGroup::query()->find($this->group)?->cell_id)->toBe($this->to->id)
        ->and($this->edgePuts)->toBe(['mzansi-bank.uwh.test' => ['cell' => 'za-e1', 'group' => $this->group], 'retail.mzansibank.co.za' => ['cell' => 'za-e1', 'group' => $this->group]])
        ->and(HqAuditEvent::query()->where('action', 'hq.customer.moved')->exists())->toBeTrue();

    $list = movesHq('GET', "customers/{$this->group}/moves")->json('data');
    expect($list[0])->toMatchArray(['id' => $move['id'], 'from' => 'za-1', 'to' => 'za-e1', 'status' => 'done', 'rows' => 43])
        ->and(array_column($list[0]['steps'], 'status'))->toBe(['done', 'done', 'done', 'done', 'done']);
    movesHq('POST', "customers/{$this->group}/move", ['to_cell_id' => $this->to->id])->assertStatus(422); // already there
});

it('calls a failed move off on both cells, and the workspace stays where it was', function (): void {
    $this->importFails = true;
    movesStaff('admin');
    movesHq('POST', "customers/{$this->group}/move", ['to_cell_id' => $this->to->id])->assertCreated();

    expect($this->calls)->toBe(['za-1.example export', 'za-1.example archive', 'za-e1.example import', 'za-e1.example finish:discard', 'za-1.example finish:cancelled'])
        ->and(DirectoryGroup::query()->find($this->group)?->cell_id)->toBe($this->from->id)
        ->and($this->edgePuts)->toBe([]);
    $move = CellMove::query()->firstOrFail();
    expect($move->status)->toBe('failed')->and($move->error)->toContain('already belong to other accounts');
    $shown = movesHq('GET', "customers/{$this->group}/moves")->json('data.0.steps');
    expect(array_column($shown, 'status'))->toBe(['done', 'done', 'stopped', 'waiting', 'waiting']);

    // It can be tried again once the problem is fixed.
    $this->importFails = false;
    movesHq('POST', "customers/{$this->group}/move", ['to_cell_id' => $this->to->id])->assertCreated();
    expect(DirectoryGroup::query()->find($this->group)?->cell_id)->toBe($this->to->id);
});

it('moves the customer in when their cell is ready, if HQ asked; only admins and owners can move', function (): void {
    CellReady::dispatch($this->otherCell->id, 'za-e2', null, true); // no customer: nothing to move
    CellReady::dispatch($this->to->id, 'za-e1', $this->group, true);
    expect(DirectoryGroup::query()->find($this->group)?->cell_id)->toBe($this->to->id);

    movesStaff('support');
    movesHq('GET', "customers/{$this->group}/moves")->assertOk();
    movesHq('POST', "customers/{$this->group}/move", ['to_cell_id' => $this->from->id])->assertForbidden();
    movesStaff('owner');
    movesHq('POST', "customers/{$this->group}/move", ['to_cell_id' => $this->otherCell->id])->assertStatus(422);
});
