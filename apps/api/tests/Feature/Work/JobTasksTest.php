<?php

declare(strict_types=1);

use App\Modules\Work\Models\JobTask;
use App\Modules\Work\Notifications\TaskAssignedToYou;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 20B (ADR-0037): tasks inside a job, a checklist with an owner and a
 * due date per line, shown as progress on cards and in each person's tasks.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->tech->forceFill(['name' => 'Thabo Khumalo'])->save();
    $this->tech2 = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->supervisor->forceFill(['name' => 'Sipho Dube'])->save();
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->supervisor);
    $this->job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Install 12 access points', 'owner_id' => $this->supervisor->id])->assertCreated()->json('data');
});

it('keeps a checklist in a job, tells the person a task is for, and shows progress', function (): void {
    $survey = api('POST', "jobs/{$this->job['id']}/tasks", ['title' => 'Site survey', 'owner_id' => $this->tech->id, 'due_at' => now()->addDay()->toIso8601String()])
        ->assertCreated()->json('data');
    expect($survey)->toMatchArray(['title' => 'Site survey', 'done' => false, 'overdue' => false])
        ->and($survey['owner'])->toBe(['id' => $this->tech->id, 'name' => 'Thabo Khumalo']);
    Notification::assertSentTo($this->tech, TaskAssignedToYou::class, fn (TaskAssignedToYou $n): bool => $n->task === 'Site survey' && $n->byName === 'Sipho Dube');
    api('POST', "jobs/{$this->job['id']}/tasks", ['title' => 'Order access points'])->assertCreated();
    api('POST', "jobs/{$this->job['id']}/tasks", ['title' => 'Mount and test'])->assertCreated();

    $page = api('GET', "jobs/{$this->job['id']}")->json('data');
    expect(collect($page['tasks'])->pluck('title')->all())->toBe(['Site survey', 'Order access points', 'Mount and test'])
        ->and($page['tasks_progress'])->toBe(['done' => 0, 'total' => 3])
        ->and(collect($page['activity'])->pluck('type'))->toContain('task_added');

    // The technician ticks off their own task, though they can't change the job.
    actAs($this->ws, $this->tech);
    expect(api('GET', 'me/tasks')->json('data.0'))->toMatchArray(['title' => 'Site survey'])
        ->and(api('GET', 'me/tasks')->json('data.0.job.reference'))->toBe($this->job['reference']);
    api('PATCH', "job-tasks/{$survey['id']}", ['done' => true])->assertOk()->assertJsonPath('data.done_by', 'Thabo Khumalo');
    api('PATCH', "job-tasks/{$survey['id']}", ['title' => 'Something else'])->assertForbidden();
    expect(api('GET', 'me/tasks')->json('data'))->toBe([]);

    // Progress shows on the list and the board.
    actAs($this->ws, $this->supervisor);
    expect(collect(api('GET', 'jobs')->json('data'))->firstWhere('id', $this->job['id'])['tasks_progress'])->toBe(['done' => 1, 'total' => 3]);
    $card = collect(api('GET', 'jobs/board')->json('data.columns'))->flatMap(fn (array $c) => $c['jobs'])->firstWhere('id', $this->job['id']);
    expect($card['tasks_progress'])->toBe(['done' => 1, 'total' => 3]);
});

it('reorders, reassigns and removes tasks, only for people who can change the job', function (): void {
    $ids = collect(['A', 'B', 'C'])->map(fn (string $t) => api('POST', "jobs/{$this->job['id']}/tasks", ['title' => "Step {$t}"])->json('data.id'))->all();
    api('PUT', "jobs/{$this->job['id']}/tasks/order", ['order' => [$ids[2], $ids[0], $ids[1]]])->assertNoContent();
    expect(collect(api('GET', "jobs/{$this->job['id']}")->json('data.tasks'))->pluck('title')->all())->toBe(['Step C', 'Step A', 'Step B']);
    api('PUT', "jobs/{$this->job['id']}/tasks/order", ['order' => [$ids[0]]])->assertNoContent(); // a subset is fine
    api('PUT', "jobs/{$this->job['id']}/tasks/order", ['order' => [$ids[0], $ids[0]]])->assertUnprocessable();

    api('PATCH', "job-tasks/{$ids[0]}", ['owner_id' => $this->tech2->id])->assertOk();
    api('PATCH', "job-tasks/{$ids[0]}", ['owner_id' => $this->dev->id])->assertUnprocessable()
        ->assertJsonPath('detail', 'Choose someone who works in this company.');
    api('DELETE', "job-tasks/{$ids[1]}")->assertNoContent();
    expect(api('GET', "jobs/{$this->job['id']}")->json('data.tasks_progress.total'))->toBe(2);

    // Another company's staff can't see or change them.
    actAs($this->ws, $this->dev);
    api('PATCH', "job-tasks/{$ids[0]}", ['done' => true])->assertNotFound();
    api('POST', "jobs/{$this->job['id']}/tasks", ['title' => 'Sneaky'])->assertNotFound();
});

it('never shows one group’s tasks to another', function (): void {
    $id = api('POST', "jobs/{$this->job['id']}/tasks", ['title' => 'Site survey', 'owner_id' => $this->tech->id])->json('data.id');

    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->patchJson($other->url("job-tasks/{$id}"), ['done' => true])->assertNotFound();
    expect($other->within(fn () => count(DB::select('select id from work_job_tasks'))))->toBe(0)
        ->and($other->within(fn () => JobTask::query()->count()))->toBe(0);
});
