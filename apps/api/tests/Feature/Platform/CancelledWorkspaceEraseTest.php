<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/*
 * Sprint 53I (ADR-0149): a cell's side of deleting a cancelled workspace 90
 * days on. Every row, the people who belong nowhere else, and its files go;
 * another workspace is untouched; a workspace that isn't cancelled can't be
 * deleted, whoever asks.
 * Runs on the owner connection inside a transaction the test rolls back, as
 * GroupMoveTest does.
 */
beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('brand');
    $this->owner = DB::connection('pgsql_owner');
    $this->owner->beginTransaction();
    $this->previous = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_owner');
    $this->ws = Workspace::create('Kasi Cafe', ['Kasi Cafe Catering']);
    $this->cook = $this->ws->addMember('staff', 'Kasi Cafe Catering');
    $this->other = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->g = $this->ws->group->id;
    Storage::disk('local')->put("{$this->g}/c1/jobs/j1/photo.jpg", 'x');
    Storage::disk('local')->put("documents/{$this->g}/quote.pdf", 'x');
    Storage::disk('brand')->put("{$this->g}/c1/logo.png", 'x');
    Storage::disk('local')->put("{$this->other->group->id}/c2/jobs/j2/photo.jpg", 'keep');
});

afterEach(function (): void {
    DB::setDefaultConnection($this->previous);
    $this->owner->rollBack();
});

function entitlement(string $groupId, string $status): void
{
    $db = DB::connection('pgsql_owner');
    $db->select("select set_config('app.group_id', ?, true)", [$groupId]);
    $db->table('organisation_entitlements')->updateOrInsert(['group_id' => $groupId], ['package_key' => 'starter', 'package_name' => 'Starter', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
}

it('deletes a cancelled workspace’s rows, people and files, and nothing of another workspace', function (): void {
    entitlement($this->g, 'cancelled');
    $cook = $this->cook->id;
    $owner = $this->ws->owner->id;

    $out = fromControlPlane('POST', "/internal/v1/groups/{$this->g}/erase", ['confirm' => $this->g])->assertOk()->json('data');
    expect($out)->toBe(['rows' => true, 'files' => 3]);

    $this->ws->within(fn () => expect([DB::table('groups')->where('id', $this->g)->count(), DB::table('companies')->where('group_id', $this->g)->count(),
        DB::table('memberships')->where('group_id', $this->g)->count(), DB::table('domains')->where('group_id', $this->g)->count()])->toBe([0, 0, 0, 0]));
    expect(DB::table('users')->whereIn('id', [$cook, $owner])->count())->toBe(0);
    expect(Storage::disk('local')->allFiles($this->g))->toBe([])
        ->and(Storage::disk('local')->exists("documents/{$this->g}/quote.pdf"))->toBeFalse()
        ->and(Storage::disk('brand')->allFiles($this->g))->toBe([]);

    // The other workspace: rows and files all there.
    $this->other->within(fn () => expect(DB::table('companies')->where('group_id', $this->other->group->id)->count())->toBe(2));
    expect(Storage::disk('local')->get("{$this->other->group->id}/c2/jobs/j2/photo.jpg"))->toBe('keep');
});

it('refuses a workspace that isn’t cancelled, an unsigned call and a mismatched confirmation', function (): void {
    entitlement($this->g, 'active');
    fromControlPlane('POST', "/internal/v1/groups/{$this->g}/erase", ['confirm' => $this->g])->assertStatus(409);
    entitlement($this->g, 'cancelled');
    fromControlPlane('POST', "/internal/v1/groups/{$this->g}/erase", ['confirm' => $this->g], 'wrong-key')->assertUnauthorized();
    fromControlPlane('POST', "/internal/v1/groups/{$this->g}/erase", ['confirm' => $this->other->group->id])->assertUnprocessable();
    $this->ws->within(fn () => expect(DB::table('companies')->where('group_id', $this->g)->count())->toBe(2));
    expect(Storage::disk('local')->exists("documents/{$this->g}/quote.pdf"))->toBeTrue();
});
