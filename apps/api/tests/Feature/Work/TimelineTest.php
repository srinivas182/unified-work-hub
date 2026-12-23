<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 24A (ADR-0054): projects on a timeline. Jobs inside a project, jobs
 * that wait for others, dragging that pushes the waiting jobs later, the
 * critical path and spare days, milestones and a baseline.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->lead);
    $this->project = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Soweto Primary: campus Wi-Fi'])->assertCreated()->json('data.id');
    $job = function (string $title, string $start, string $due): string {
        $id = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => $title, 'starts_at' => "{$start}T08:00:00+02:00", 'due_at' => "{$due}T17:00:00+02:00"])->json('data.id');
        api('PUT', "jobs/{$id}/project", ['project_id' => $this->project])->assertOk();

        return $id;
    };
    $this->survey = $job('Site survey', '2027-01-11', '2027-01-12');
    $this->cable = $job('Run cabling', '2027-01-13', '2027-01-19');
    $this->install = $job('Install access points', '2027-01-20', '2027-01-22');
    $this->signage = $job('Order signage', '2027-01-13', '2027-01-14');
    api('POST', "jobs/{$this->cable}/waits-for", ['depends_on_id' => $this->survey])->assertCreated();
    api('POST', "jobs/{$this->install}/waits-for", ['depends_on_id' => $this->cable])->assertCreated();
});

function bar(array $timeline, string $id): array
{
    return collect($timeline['jobs'])->firstWhere('id', $id);
}

it('shows the project with what waits for what, the critical path and spare days', function (): void {
    $t = api('GET', "jobs/{$this->project}/timeline")->assertOk()->json('data');
    expect($t['jobs'])->toHaveCount(4)->and($t['dependencies'])->toHaveCount(2)
        ->and(bar($t, $this->survey))->toMatchArray(['critical' => true, 'slack_days' => 0])
        ->and(bar($t, $this->install))->toMatchArray(['critical' => true, 'slack_days' => 0])
        ->and(bar($t, $this->signage))->toMatchArray(['critical' => false, 'slack_days' => 8]);
    expect(api('GET', "projects?company_id={$this->ekasi}")->json('data.0'))->toMatchArray(['id' => $this->project, 'jobs' => 4, 'done' => 0]);
});

it('pushes jobs that wait later when one runs over, says what moved, and can be undone', function (): void {
    $r = api('POST', "jobs/{$this->survey}/timeline/move", ['starts_at' => '2027-01-11T08:00:00+02:00', 'due_at' => '2027-01-14T17:00:00+02:00'])->assertOk()->json('data');
    expect(array_column($r['moved'], 'reference'))->toHaveCount(3)
        ->and(substr(bar($r['timeline'], $this->cable)['starts_at'], 0, 10))->toBe('2027-01-15')
        ->and(substr(bar($r['timeline'], $this->cable)['due_at'], 0, 10))->toBe('2027-01-21')
        ->and(substr(bar($r['timeline'], $this->install)['starts_at'], 0, 10))->toBe('2027-01-22')
        ->and(substr(bar($r['timeline'], $this->signage)['starts_at'], 0, 10))->toBe('2027-01-13');

    // Undo: put each back as it was, without pushing anything.
    foreach (array_reverse($r['moved']) as $m) {
        api('POST', "jobs/{$m['id']}/timeline/move", ['starts_at' => $m['from']['starts_at'], 'due_at' => $m['from']['due_at'], 'cascade' => false])->assertOk();
    }
    $t = api('GET', "jobs/{$this->project}/timeline")->json('data');
    expect(substr(bar($t, $this->cable)['starts_at'], 0, 10))->toBe('2027-01-13');

    // Moving earlier never drags the waiting jobs earlier.
    api('POST', "jobs/{$this->survey}/timeline/move", ['starts_at' => '2027-01-04T08:00:00+02:00', 'due_at' => '2027-01-05T17:00:00+02:00'])->assertOk();
    expect(substr(bar(api('GET', "jobs/{$this->project}/timeline")->json('data'), $this->cable)['starts_at'], 0, 10))->toBe('2027-01-13');
    api('POST', "jobs/{$this->survey}/timeline/move", ['starts_at' => '2027-01-06T08:00:00+02:00', 'due_at' => '2027-01-05T17:00:00+02:00'])->assertUnprocessable();
});

it('refuses links that go round in circles or leave the project, and honours a lag', function (): void {
    api('POST', "jobs/{$this->survey}/waits-for", ['depends_on_id' => $this->install])->assertUnprocessable()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/loop');
    $other = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Not in the project'])->json('data.id');
    api('POST', "jobs/{$this->survey}/waits-for", ['depends_on_id' => $other])->assertUnprocessable();

    $r = api('POST', "jobs/{$this->signage}/waits-for", ['depends_on_id' => $this->survey, 'lag_days' => 3])->assertCreated()->json('data');
    expect(substr(bar($r['timeline'], $this->signage)['starts_at'], 0, 10))->toBe('2027-01-16');
    $dep = collect($r['timeline']['dependencies'])->firstWhere('to', $this->signage);
    expect($dep['lag_days'])->toBe(3);
    expect(api('DELETE', "job-dependencies/{$dep['id']}")->assertOk()->json('data.dependencies'))->toHaveCount(2);
});

it('saves a baseline and shows how many days each job slipped; marks milestones', function (): void {
    api('POST', "jobs/{$this->project}/baseline")->assertOk()->assertJsonPath('data.project.baseline_saved_at', fn ($v) => $v !== null);
    api('POST', "jobs/{$this->cable}/timeline/move", ['starts_at' => '2027-01-13T08:00:00+02:00', 'due_at' => '2027-01-21T17:00:00+02:00'])->assertOk();
    $t = api('GET', "jobs/{$this->project}/timeline")->json('data');
    expect(bar($t, $this->cable)['slipped_days'])->toBe(2)->and(bar($t, $this->install)['slipped_days'])->toBe(2)->and(bar($t, $this->survey)['slipped_days'])->toBe(0);

    $handover = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Hand over to the school', 'due_at' => '2027-01-29T12:00:00+02:00'])->json('data.id');
    $t = api('PUT', "jobs/{$handover}/project", ['project_id' => $this->project, 'milestone' => true])->assertOk()->json('data');
    expect(bar($t, $handover))->toMatchArray(['milestone' => true])->and(bar($t, $handover)['starts_at'])->toBe(bar($t, $handover)['due_at']);
});

it('keeps projects to one level, one company, and people who can see and change them', function (): void {
    $sub = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Sub'])->json('data.id');
    api('PUT', "jobs/{$sub}/project", ['project_id' => $this->cable])->assertUnprocessable(); // the cabling job is inside a project
    api('PUT', "jobs/{$this->project}/project", ['project_id' => $sub])->assertUnprocessable(); // a project can't go inside another
    $juloJob = null;
    actAs($this->ws, $this->dev);
    $juloJob = api('POST', 'jobs', ['company_id' => $this->julo, 'title' => 'App screens'])->json('data.id');
    api('GET', "jobs/{$this->project}/timeline")->assertNotFound();
    api('POST', "jobs/{$this->survey}/timeline/move", ['starts_at' => null, 'due_at' => null])->assertNotFound();
    api('PUT', "jobs/{$juloJob}/project", ['project_id' => $this->project])->assertNotFound();
    api('GET', "projects?company_id={$this->ekasi}")->assertForbidden();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->addMember('company_owner', 'Other Co'));
    $this->withHeader('Origin', 'http://'.$other->host())->getJson('http://'.$other->host()."/api/v1/jobs/{$this->project}/timeline")->assertNotFound();
});
