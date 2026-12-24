<?php

declare(strict_types=1);

use App\Modules\Platform\Services\GroupRestore;
use Illuminate\Support\Facades\DB;
use Tests\Support\Workspace;

/*
 * Sprint 31B (ADR-0083): one customer group put back from a backup, without
 * touching any other group, and with row-level security forced again before
 * the restore commits. Runs on the owner connection (as the real restore
 * does), inside a transaction the test rolls back.
 */
beforeEach(function (): void {
    $this->owner = DB::connection('pgsql_owner');
    $this->owner->beginTransaction();
    $this->previous = DB::getDefaultConnection();
    DB::setDefaultConnection('pgsql_owner');
});

afterEach(function (): void {
    DB::setDefaultConnection($this->previous);
    $this->owner->rollBack();
});

function forced(): array
{
    return array_column(DB::connection('pgsql_owner')->select("select relname from pg_class where relkind = 'r' and relforcerowsecurity order by 1"), 'relname');
}

it('puts one group back as it was in the backup and leaves the other group alone', function (): void {
    $a = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $b = Workspace::create('Mzansi Rival', ['Rival Two']);
    $restore = app(GroupRestore::class);
    $forcedBefore = forced();
    expect($forcedBefore)->not->toBeEmpty();

    $backup = $restore->export($this->owner, $a->group->id);
    expect($backup['groups'])->toHaveCount(1)->and($backup['companies'])->toHaveCount(2)->and($backup['users'])->not->toBeEmpty();
    $tables = $restore->tables($this->owner);
    expect(array_search('groups', $tables, true))->toBeLessThan(array_search('companies', $tables, true));

    // An accident in group A, and ordinary work in group B, after the backup.
    $set = fn (string $group) => $this->owner->statement("select set_config('app.group_id', ?, true)", [$group]);
    $set($a->group->id);
    $this->owner->update("update companies set name = 'Broken' where group_id = ?", [$a->group->id]);
    $this->owner->delete('delete from memberships where group_id = ? and user_id <> ?', [$a->group->id, $a->owner->id]);
    $set($b->group->id);
    $this->owner->update("update companies set name = 'Rival renamed' where group_id = ? and name = 'Rival Two'", [$b->group->id]);
    $bBefore = $restore->export($this->owner, $b->group->id);

    expect($restore->compare($this->owner, $a->group->id, $backup)['companies'])->toBe(['back' => 0, 'changed' => 2, 'newer' => 0]);
    $counts = $restore->restore($this->owner, $a->group->id, $backup);
    expect($counts['restored'])->toBeGreaterThan(5);

    expect($restore->compare($this->owner, $a->group->id, $backup))->toBe([])
        ->and(array_column($restore->export($this->owner, $a->group->id)['companies'], 'name'))->toEqualCanonicalizing(['Gatsheni Holdings', 'Ekasi iT Solutions'])
        ->and($restore->export($this->owner, $b->group->id))->toEqual($bBefore)
        ->and(forced())->toBe($forcedBefore); // row-level security forced again before commit
});

it('refuses a backup that holds another group’s rows', function (): void {
    $a = Workspace::create('Gatsheni Holdings');
    $b = Workspace::create('Mzansi Rival');
    $restore = app(GroupRestore::class);
    $backup = $restore->export($this->owner, $a->group->id);
    $backup['companies'][] = $restore->export($this->owner, $b->group->id)['companies'][0];

    expect(fn () => $restore->restore($this->owner, $a->group->id, $backup))->toThrow(RuntimeException::class, 'another group');
});
