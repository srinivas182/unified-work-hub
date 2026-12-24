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
    $r = test()->withHeader('Origin', test()->origin)->getJson(test()->ws->url($path));
    expect($r->status())->toBe(200, "{$path}: ".$r->getContent());
    $count = count(DB::getQueryLog());
    if (getenv('UWH_QDUMP') && str_starts_with($path, (string) getenv('UWH_QDUMP'))) {
        file_put_contents('/tmp/q-'.$count.'.txt', implode("\n", array_column(DB::getQueryLog(), 'query')));
    }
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
            api('POST', 'feedback', ['kind' => 'idea', 'title' => "Idea number {$i}", 'different' => true])->assertCreated();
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

/*
 * Sprint 26D: the screens added in Sprints 21–26 (staff, leave, modules,
 * service desk, sales, time, purchasing, quotes, invoices, calendar,
 * integrations) hold their query counts as people, staff records and leave grow.
 */
it('keeps query counts flat for the newer modules as a company grows', function (): void {
    Notification::fake();
    $ekasi = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $types = collect(api('GET', "leave/settings?company_id={$ekasi}")->json('data.types'))->keyBy('kind');
    $day = 0;
    $add = function (int $n) use ($ekasi, $types, &$day): void {
        foreach (range(1, $n) as $i) {
            $user = test()->ws->addMember('staff', 'Ekasi iT Solutions');
            $record = api('POST', 'staff', ['company_id' => $ekasi, 'full_name' => "Person {$user->id}", 'job_title' => 'Technician', 'start_date' => '2024-01-08', 'manager_id' => test()->ws->owner->id])
                ->assertCreated()->json('data.record.id');
            test()->ws->within(fn () => DB::table('staff_records')->where('id', $record)->update(['user_id' => $user->id]));
            $from = now()->addDays(10 + $day++)->next('Monday')->toDateString();
            api('POST', 'leave/requests', ['type_id' => $types['annual']['id'], 'staff_record_id' => $record, 'from' => $from, 'to' => $from])->assertCreated();
            test()->travel(1)->minutes();
        }
    };
    $month = now()->addDays(14)->format('Y-m');
    $from = now()->startOfWeek()->toDateString();
    $to = now()->startOfWeek()->addDays(7)->toDateString();
    $paths = ['staff', "leave/team?company_id={$ekasi}", "leave/requests?company_id={$ekasi}&scope=team", "leave/month?company_id={$ekasi}&month={$month}",
        'leave/me', "leave/away?company_id={$ekasi}&from=".now()->toDateString().'&to='.now()->addDays(28)->toDateString(), "companies/{$ekasi}/modules",
        "desk/board?company_id={$ekasi}", "sales/board?company_id={$ekasi}", "time/team?company_id={$ekasi}", "purchasing/requests?company_id={$ekasi}", "billing/quotes?company_id={$ekasi}", "billing/invoices?company_id={$ekasi}", 'integrations', "calendar/events?from={$from}&to={$to}"];
    $add(2);
    $small = [];
    foreach ($paths as $path) {
        queriesFor($path);
        $small[$path] = queriesFor($path);
    }
    $add(10);
    foreach ($paths as $path) {
        queriesFor($path); // warm the workspace lookup again after the clock moved
        $large = queriesFor($path);
        expect($large)->toBe($small[$path], "{$path}: {$small[$path]} queries with 2 staff, {$large} with 12")
            ->and($large)->toBeLessThanOrEqual(30);
    }
});
