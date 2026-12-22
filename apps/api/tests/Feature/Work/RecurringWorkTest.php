<?php

declare(strict_types=1);

use App\Modules\Work\Jobs\RunRecurringJobs;
use App\Modules\Work\Models\RecurringDue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 20G (ADR-0042): checklist templates and recurring jobs.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->supervisor);
});

function surveyTemplate(): string
{
    return api('POST', 'task-templates', ['company_id' => test()->ekasi, 'name' => 'Site survey', 'tasks' => [
        ['title' => 'Measure the rooms', 'due_days' => 0], ['title' => 'Photos of the cabinet', 'due_days' => 1], ['title' => 'Send the quote'],
    ]])->assertCreated()->json('data.id');
}

it('keeps a checklist and adds it to a job in one go', function (): void {
    $template = surveyTemplate();
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Survey at Soweto Primary'])->json('data.id');

    api('POST', "jobs/{$job}/task-templates", ['template_id' => $template])->assertOk()->assertJsonPath('added', 3);
    expect(collect(api('GET', "jobs/{$job}")->json('data.tasks'))->pluck('title')->all())->toBe(['Measure the rooms', 'Photos of the cabinet', 'Send the quote']);

    api('PUT', "task-templates/{$template}", ['name' => 'Site survey v2', 'tasks' => [['title' => 'Measure']]])->assertOk()->assertJsonPath('data.name', 'Site survey v2');
});

it('makes a recurring job when it is due, with its checklist, then moves on to the next date', function (): void {
    $template = surveyTemplate();
    $id = api('POST', 'recurring-jobs', [
        'company_id' => $this->ekasi, 'title' => 'Monthly server check: Orlando Clinic', 'priority' => 'high', 'owner_id' => $this->tech->id,
        'template_id' => $template, 'every' => 1, 'unit' => 'month', 'due_after_days' => 3, 'starts_on' => now()->addDay()->toDateString(),
    ])->assertCreated()->json('data.id');
    expect(RecurringDue::query()->whereKey($id)->exists())->toBeTrue();

    // Nothing yet; then a day later it's made.
    RunRecurringJobs::dispatchSync($this->ws->group->id);
    expect(collect(api('GET', 'jobs')->json('data'))->pluck('title'))->not->toContain('Monthly server check: Orlando Clinic');

    $this->travel(2)->days();
    RunRecurringJobs::dispatchSync($this->ws->group->id);
    $made = collect(api('GET', 'jobs')->json('data'))->firstWhere('title', 'Monthly server check: Orlando Clinic');
    expect($made)->not->toBeNull()->and($made['priority'])->toBe('high')->and($made['owner']['id'])->toBe($this->tech->id);
    expect(api('GET', "jobs/{$made['id']}")->json('data.tasks_progress'))->toBe(['done' => 0, 'total' => 3]);

    // Running again the same day makes nothing more; the next run is a month on.
    RunRecurringJobs::dispatchSync($this->ws->group->id);
    expect(collect(api('GET', 'jobs')->json('data'))->where('title', 'Monthly server check: Orlando Clinic'))->toHaveCount(1);
    $row = collect(api('GET', 'recurring-jobs')->json('data'))->firstWhere('id', $id);
    expect($row['last_job_id'])->toBe($made['id'])->and(now()->diffInDays($row['next_run_at']))->toBeGreaterThan(25);
});

it('needs the right to create jobs, and to give them to others', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', 'recurring-jobs', ['company_id' => $this->ekasi, 'title' => 'X', 'owner_id' => $this->supervisor->id, 'every' => 1, 'unit' => 'week', 'starts_on' => now()->toDateString()])
        ->assertForbidden();
    api('POST', 'recurring-jobs', ['company_id' => $this->ekasi, 'title' => 'My weekly round', 'owner_id' => $this->tech->id, 'every' => 1, 'unit' => 'week', 'starts_on' => now()->toDateString()])
        ->assertCreated();
    api('POST', 'recurring-jobs', ['company_id' => $this->ekasi, 'title' => 'X', 'every' => 1, 'unit' => 'year', 'starts_on' => now()->toDateString()])->assertUnprocessable();
});

it('keeps templates and recurring jobs inside their company and workspace', function (): void {
    $template = surveyTemplate();
    $id = api('POST', 'recurring-jobs', ['company_id' => $this->ekasi, 'title' => 'Weekly', 'every' => 1, 'unit' => 'week', 'starts_on' => now()->toDateString()])->json('data.id');

    actAs($this->ws, $this->dev);
    expect(api('GET', 'task-templates')->json('data'))->toBe([])->and(api('GET', 'recurring-jobs')->json('data'))->toBe([]);
    api('DELETE', "recurring-jobs/{$id}")->assertNotFound();
    $devJob = api('POST', 'jobs', ['company_id' => $this->julocode, 'title' => 'App release'])->json('data.id');
    api('POST', "jobs/{$devJob}/task-templates", ['template_id' => $template])->assertNotFound();

    $other = Workspace::create();
    $other->within(fn () => expect([DB::table('work_task_templates')->count(), DB::table('work_recurring_jobs')->count()])->toBe([0, 0]));
});
