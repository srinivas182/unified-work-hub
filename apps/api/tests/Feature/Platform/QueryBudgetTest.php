<?php

declare(strict_types=1);

use App\Modules\Audit\Contracts\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Performance baseline we can hold in CI (Sprint 6): the number of database
 * queries the busiest screens make must not grow with the number of people
 * or events. A creeping count is how N+1 problems reach production.
 */

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
});

function queriesFor(string $path): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->withHeader('Origin', test()->origin)->getJson(test()->ws->url($path))->assertOk();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

function grow(Workspace $ws, int $people): void
{
    foreach (range(1, $people) as $i) {
        $ws->addMember('staff', $i % 2 === 0 ? 'Ekasi iT Solutions' : 'Julocode');
    }
    $ws->within(function () use ($ws, $people): void {
        foreach (range(1, $people) as $i) {
            app(AuditTrail::class)->record('organisation.company.renamed', 'company', $ws->companyId('Julocode'), $ws->companyId('Julocode'));
        }
    });
}

it('keeps query counts flat as a workspace grows', function (string $path, int $budget): void {
    grow($this->ws, 5);
    actAs($this->ws, $this->ws->owner);
    queriesFor($path); // warm up: the first request also loads the session and caches
    $small = queriesFor($path);

    grow($this->ws, 40);
    $large = queriesFor($path);

    expect($large)->toBe($small, "{$path}: {$small} queries with 5 people, {$large} with 45")
        ->and($large)->toBeLessThanOrEqual($budget);
})->with([
    'me' => ['me', 12],
    'companies' => ['companies', 12],
    'people' => ['people', 12],
    'roles' => ['roles', 12],
    'audit log' => ['audit-events', 10],
    'invitations' => ['invitations', 10],
    'group dashboard' => ['dashboard?view=group', 40],
    'my dashboard' => ['dashboard?view=me', 30],
    'search' => ['search?q=EKA', 20],
    'approvals' => ['approvals?show=all', 15],
]);

/*
 * Sprint 20: the screens added in Sprints 13–19 hold their query counts as
 * work grows (jobs, comments, clients, ideas, approvals), not just people.
 */
it('keeps query counts flat as work grows', function (): void {
    Notification::fake();
    $ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $first = api('POST', 'jobs', ['company_id' => $ekasi, 'title' => 'Job 0'])->assertCreated()->json('data');
    $add = function (int $from, int $to) use ($ekasi, $first): void {
        foreach (range($from, $to) as $i) {
            test()->travel(1)->minutes(); // stay inside the per-minute limits
            api('POST', 'jobs', ['company_id' => $ekasi, 'title' => "Job {$i}"])->assertCreated();
            api('POST', "jobs/{$first['id']}/comments", ['body' => "Note {$i}"])->assertCreated();
            api('POST', "jobs/{$first['id']}/tasks", ['title' => "Task {$i}", 'owner_id' => test()->ws->owner->id])->assertCreated();
            api('POST', 'clients', ['name' => "Client {$i}", 'emails' => ["client{$i}@example.invalid"], 'home_company_id' => $ekasi])->assertCreated();
            api('POST', 'feedback', ['kind' => 'idea', 'title' => "Idea number {$i}"])->assertCreated();
            api('POST', 'approvals', ['company_id' => $ekasi, 'subject_type' => 'expense', 'title' => "Fuel {$i}", 'amount' => 10_000])->assertCreated();
        }
    };
    $paths = ['jobs', 'jobs/board', 'me/tasks', "jobs/{$first['id']}", "jobs/{$first['id']}/links", 'clients', 'feedback?kind=idea', 'workflows', 'approvals?show=all', 'inbox/conversations', 'routing/rules', 'me/preferences', 'setup/packs'];
    $add(1, 2);
    $small = [];
    foreach ($paths as $path) {
        queriesFor($path);
        $small[$path] = queriesFor($path);
    }
    $add(3, 12);
    foreach ($paths as $path) {
        $large = queriesFor($path);
        expect($large)->toBe($small[$path], "{$path}: {$small[$path]} queries with 3 of each, {$large} with 13")
            ->and($large)->toBeLessThanOrEqual(25);
    }
});
