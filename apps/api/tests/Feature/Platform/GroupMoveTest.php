<?php

declare(strict_types=1);

use App\Modules\Platform\Services\GroupMove;
use App\Modules\Platform\Services\GroupRestore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Checks filter by group: in CI the owner is a superuser, which row-level security doesn't limit.
 *
 * Sprint 47A-2 (ADR-0134): a cell's side of moving a workspace. One test
 * database stands in for both cells: the workspace leaves (export), its data
 * is cleared as if it had never been here, then it arrives (import).
 * Runs on the owner connection, as the real move does, inside a transaction
 * the test rolls back.
 */
beforeEach(function (): void {
    Storage::fake('local');
    $this->owner = DB::connection('pgsql_owner');
    $this->owner->beginTransaction();
    $this->previous = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_owner');
    $this->ws = Workspace::create('Mzansi Bank', ['Mzansi Bank Retail']);
    $this->origin = 'http://'.$this->ws->host();
    $this->clerk = $this->ws->addMember('staff', 'Mzansi Bank Retail');
    $this->other = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->move = '0195a3c2-7b1e-7d4f-9a10-2c3d4e5f6a7b';
});

afterEach(function (): void {
    DB::setDefaultConnection($this->previous);
    $this->owner->rollBack();
});

function moveCall(string $what, array $body): TestResponse
{
    return fromControlPlane('POST', '/internal/v1/moves/'.test()->move.'/'.$what, $body);
}

it('freezes, exports, arrives intact elsewhere and clears the old copy, without touching another workspace', function (): void {
    $restore = app(GroupRestore::class);
    $group = $this->ws->group->id;
    $before = array_map('count', $restore->export($this->owner, $group));
    unset($before['audit_events']); // the move itself is audited
    $otherBefore = $restore->export($this->owner, $this->other->group->id);

    $out = moveCall('export', ['group_id' => $group])->assertOk()->json('data');
    expect($out['tables']['companies'])->toBe(2)->and($out['tables']['memberships'])->toBe($before['memberships']);

    // While it's copied: people can look but not change anything.
    actAs($this->ws, $this->clerk);
    api('GET', 'me')->assertOk();
    api('POST', 'jobs', ['title' => 'Fix the ATM'])->assertStatus(503)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'workspace-moving'))->assertHeader('Retry-After', '60');

    $archive = moveCall('archive', ['group_id' => $group])->assertOk()->getContent();
    expect(hash('sha256', (string) $archive))->toBe($out['sha256']);

    // "Another cell": the workspace isn't here at all.
    app(GroupMove::class)->discard($group);
    $this->ws->within(fn () => expect([DB::table('groups')->where('id', $group)->count(), DB::table('companies')->where('group_id', $group)->count(), DB::table('domains')->where('group_id', $group)->count()])->toBe([0, 0, 0]));

    moveCall('import', ['group_id' => $group, 'sha256' => str_repeat('0', 64), 'expected' => $out['tables'], 'archive' => base64_encode((string) $archive)])->assertStatus(422);
    $in = moveCall('import', ['group_id' => $group, 'sha256' => $out['sha256'], 'expected' => $out['tables'], 'archive' => base64_encode((string) $archive)])->assertOk()->json('data.tables');
    unset($in['audit_events']);
    expect($in)->toEqual($before);
    moveCall('import', ['group_id' => $group, 'sha256' => $out['sha256'], 'expected' => $out['tables'], 'archive' => base64_encode((string) $archive)])->assertStatus(409);

    // Arrived: back to normal, and sessions still work after everyone signs in.
    $this->ws->within(fn () => expect(DB::table('groups')->where('id', $group)->value('move_state'))->toBeNull());
    actAs($this->ws, $this->clerk);
    api('GET', 'me')->assertOk();

    // On the old cell, after the switch: only what tells a stale visitor to reload is kept.
    moveCall('finish', ['group_id' => $group, 'outcome' => 'moved'])->assertOk();
    $this->ws->within(fn () => expect(DB::table('companies')->where('group_id', $group)->count())->toBe(0)->and(DB::table('domains')->where('group_id', $group)->count())->toBeGreaterThan(0)
        ->and(DB::table('groups')->where('id', $group)->value('move_state'))->toBe('moved'));
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertStatus(503)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'workspace-moved'));

    expect($restore->export($this->owner, $this->other->group->id))->toEqual($otherBefore);
});

it('calls a move off cleanly: the old cell unfreezes and keeps everything', function (): void {
    $group = $this->ws->group->id;
    $restore = app(GroupRestore::class);
    $before = array_map('count', $restore->export($this->owner, $group));
    moveCall('export', ['group_id' => $group])->assertOk();
    moveCall('finish', ['group_id' => $group, 'outcome' => 'cancelled'])->assertOk();

    $after = array_map('count', $restore->export($this->owner, $group));
    unset($before['audit_events'], $after['audit_events']);
    expect($after)->toEqual($before)
        ->and(Storage::disk('local')->files('moves'))->toBe([]);
    actAs($this->ws, $this->ws->owner);
    expect(api('POST', 'jobs', ['title' => 'Fix the ATM'])->status())->not->toBe(503);
});

it('refuses unsigned move calls and a workspace that isn’t in this cell', function (): void {
    fromControlPlane('POST', '/internal/v1/moves/'.$this->move.'/export', ['group_id' => $this->ws->group->id], 'wrong-key')->assertUnauthorized();
    moveCall('export', ['group_id' => '0195a3c2-7b1e-7d4f-9a10-000000000000'])->assertNotFound();
});
