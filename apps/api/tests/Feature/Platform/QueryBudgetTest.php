<?php

declare(strict_types=1);

use App\Modules\Audit\Contracts\AuditTrail;
use Illuminate\Support\Facades\DB;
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
