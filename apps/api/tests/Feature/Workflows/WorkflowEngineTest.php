<?php

declare(strict_types=1);

use App\Modules\Approvals\Notifications\ApprovalNeeded;
use App\Modules\Workflows\Notifications\WorkflowNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->supervisor->forceFill(['name' => 'Ayanda Zulu'])->save();
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->tech->forceFill(['name' => 'Sipho Dube'])->save();
    $this->juloLead = $this->ws->addMember('supervisor', 'Julocode');
});

function newWorkflow(array $body): array
{
    return api('POST', 'workflows', ['company_id' => test()->ekasi] + $body)->assertCreated()->json('data');
}

function trace(array $result): array
{
    return array_column($result['trace'], 'summary');
}

it('is changed and tested without code, and running jobs stay on their version', function (): void {
    actAs($this->ws, $this->owner);
    $wf = newWorkflow(['name' => 'Urgent jobs', 'template' => 'urgent-job']);
    expect($wf['status'])->toBe('draft')->and($wf['draft']['definition']['steps'])->toHaveCount(4);

    // Test runs: nothing is created.
    $urgent = api('POST', "workflows/{$wf['id']}/test", ['job' => ['priority' => 'urgent', 'title' => 'Server down']])->assertOk()->json('data');
    expect($urgent['starts'])->toBeTrue()->and($urgent['status'])->toBe('done')
        ->and(trace($urgent))->toContain('Started: TEST-1 was created.', 'Told the client: “Thanks, we’ve logged this as TEST-1 and someone is on it now.”', 'Escalated to Ayanda Zulu.');
    $normal = api('POST', "workflows/{$wf['id']}/test", ['job' => ['priority' => 'normal']])->json('data');
    expect($normal['starts'])->toBeFalse();
    $this->ws->within(fn () => expect(DB::table('work_jobs')->count())->toBe(0));

    // Version 1 on; an urgent job runs it.
    api('POST', "workflows/{$wf['id']}/publish", ['notes' => 'First go'])->assertOk()->assertJsonPath('data.status', 'on')->assertJsonPath('data.version', 1);
    actAs($this->ws, $this->supervisor);
    $first = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server down', 'priority' => 'urgent', 'owner_id' => $this->tech->id])->assertCreated()->json('data');
    $run = api('GET', "jobs/{$first['id']}/workflow-runs")->assertOk()->json('data.0');
    expect($run)->toMatchArray(['workflow' => 'Urgent jobs', 'version' => 1, 'status' => 'waiting', 'waiting_kind' => 'timer'])
        ->and(array_column($run['steps'], 'summary'))->toContain('Didn’t message the client: the job didn’t come from an email or WhatsApp.')
        ->and(collect($run['steps'])->pluck('summary')->first(fn ($s) => str_starts_with($s, 'Created task')))->toStartWith('Created task “Call the client about EKA-1” for Sipho Dube, due Mon 08:30');

    // Change it: escalate to the company owner after 30 minutes. Version 2.
    actAs($this->ws, $this->owner);
    $def = api('GET', "workflows/{$wf['id']}")->json('data.active.definition');
    $def['steps'][3]['after_minutes'] = 30;
    $def['steps'][3]['to'] = [['kind' => 'role', 'role' => 'company_owner']];
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $def])->assertOk();
    expect(trace(api('POST', "workflows/{$wf['id']}/test", ['version' => 'draft', 'job' => ['priority' => 'urgent']])->json('data')))->toContain('Escalated to '.$this->owner->name.'.');
    api('POST', "workflows/{$wf['id']}/publish")->assertOk()->assertJsonPath('data.version', 2);

    // The first job is still on version 1: after an hour its supervisor hears, not the owner.
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:01', 'Africa/Johannesburg'));
    $this->artisan('workflows:wake')->assertSuccessful();
    Notification::assertSentTo($this->supervisor, WorkflowNotice::class, fn (WorkflowNotice $n): bool => $n->subject === 'Escalated: EKA-1');
    Notification::assertNotSentTo($this->owner, WorkflowNotice::class);
    actAs($this->ws, $this->supervisor);
    expect(api('GET', "jobs/{$first['id']}/workflow-runs")->json('data.0'))->toMatchArray(['version' => 1, 'status' => 'done']);

    // New jobs run version 2.
    $second = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Router down', 'priority' => 'urgent'])->json('data');
    expect(api('GET', "jobs/{$second['id']}/workflow-runs")->json('data.0.version'))->toBe(2);

    // Tasks the workflow made don't start workflows themselves (no loops), and published versions can't be edited.
    $this->ws->within(function () use ($wf): void {
        expect(DB::table('wf_runs')->count())->toBe(2);
        expect(fn () => DB::transaction(fn () => DB::table('wf_versions')->where('workflow_id', $wf['id'])->where('number', 1)->update(['notes' => 'sneaky'])))
            ->toThrow(QueryException::class);
    });
});

it('asks for approval, waits, and hands over to another company when approved', function (): void {
    actAs($this->ws, $this->ws->owner);
    $wf = api('POST', 'workflows', ['name' => 'Big network jobs'])->assertCreated()->json('data');
    $definition = ['steps' => [
        ['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [['field' => 'job.priority', 'op' => 'in', 'value' => ['high', 'urgent']]], 'next' => 'big'],
        ['id' => 'big', 'type' => 'condition', 'label' => 'Over R100 000', 'conditions' => [['field' => 'job.custom.quote_amount', 'op' => 'gte', 'value' => 100000]], 'then' => 'approve', 'else' => null],
        ['id' => 'approve', 'type' => 'approval', 'subject_type' => 'quote', 'title' => 'Quote for {{job.reference}}', 'amount_field' => 'job.custom.quote_amount', 'approved' => 'app', 'rejected' => 'tell'],
        ['id' => 'app', 'type' => 'handover', 'to_company' => $this->julocode, 'to' => ['kind' => 'role', 'role' => 'supervisor'], 'title' => 'Booking app for {{job.reference}}', 'next' => null],
        ['id' => 'tell', 'type' => 'message', 'to' => [['kind' => 'job_owner']], 'text' => 'The quote for {{job.reference}} was not approved.', 'next' => null],
    ]];
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $definition])->assertOk();
    $test = api('POST', "workflows/{$wf['id']}/test", ['company_id' => $this->ekasi, 'job' => ['priority' => 'high', 'custom' => ['quote_amount' => 185000]], 'assume' => ['approval' => 'rejected']])->json('data');
    expect(trace($test))->toBe(['Started: TEST-1 was created.', 'Over R100 000: yes.', 'Not approved: Quote for TEST-1.', 'Told nobody (no one has that role yet): “The quote for TEST-1 was not approved.”']);
    api('POST', "workflows/{$wf['id']}/publish")->assertOk();

    actAs($this->ws, $this->supervisor);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Campus network', 'priority' => 'high'])->json('data');
    // No quote amount when it was created: the condition says no and the run finishes.
    expect(api('GET', "jobs/{$job['id']}/workflow-runs")->json('data.0.status'))->toBe('done');

    // Version 2 starts when a job becomes high priority, by which time the amount is known.
    actAs($this->ws, $this->ws->owner);
    $def = api('GET', "workflows/{$wf['id']}")->json('data.active.definition');
    $def['steps'][0]['event'] = 'job.priority_changed';
    $def['steps'][0]['conditions'] = [['field' => 'event.to', 'op' => 'in', 'value' => ['high', 'urgent']]];
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => $def])->assertOk();
    api('POST', "workflows/{$wf['id']}/publish")->assertOk();
    actAs($this->ws, $this->supervisor);
    $job3 = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Campus network', 'owner_id' => $this->tech->id])->json('data');
    $this->ws->within(fn () => DB::table('work_jobs')->where('id', $job3['id'])->update(['custom_fields' => json_encode(['quote_amount' => 185000])]));
    api('PATCH', "jobs/{$job3['id']}", ['priority' => 'urgent'])->assertOk();
    $run = api('GET', "jobs/{$job3['id']}/workflow-runs")->json('data.0');
    expect($run)->toMatchArray(['status' => 'waiting', 'waiting_kind' => 'approval']);
    Notification::assertSentTo($this->owner, ApprovalNeeded::class, fn (ApprovalNeeded $n): bool => $n->title === 'Quote for EKA-2' && $n->amountText === 'R185 000,00');

    actAs($this->ws, $this->owner);
    $approval = api('GET', 'approvals')->json('data.0.id');
    api('POST', "approvals/{$approval}/decide", ['decision' => 'approve'])->assertOk();
    actAs($this->ws, $this->supervisor);
    $run = api('GET', "jobs/{$job3['id']}/workflow-runs")->json('data.0');
    expect($run['status'])->toBe('done')->and(collect($run['steps'])->last()['summary'])->toBe('Handed over to Julocode as “Booking app for EKA-2”.');
    actAs($this->ws, $this->juloLead);
    $handed = api('GET', 'jobs?company_id='.$this->julocode)->json('data.0');
    expect($handed)->toMatchArray(['title' => 'Booking app for EKA-2'])->and($handed['owner']['id'])->toBe($this->juloLead->id);
});

it('waits for a task to be done before moving on', function (): void {
    actAs($this->ws, $this->owner);
    $wf = newWorkflow(['name' => 'Site survey first']);
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [
        ['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [], 'next' => 'survey'],
        ['id' => 'survey', 'type' => 'task', 'title' => 'Site survey for {{job.reference}}', 'assign' => ['kind' => 'role', 'role' => 'staff'], 'wait' => true, 'next' => 'tell'],
        ['id' => 'tell', 'type' => 'message', 'to' => [['kind' => 'role', 'role' => 'supervisor']], 'text' => 'Survey done for {{job.reference}}: please quote.', 'next' => null],
    ]]])->assertOk();
    api('POST', "workflows/{$wf['id']}/publish")->assertOk();

    actAs($this->ws, $this->supervisor);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'New office'])->json('data');
    expect(api('GET', "jobs/{$job['id']}/workflow-runs")->json('data.0.waiting_kind'))->toBe('task');
    // The task is on the job's checklist and in the technician's tasks (Sprint 20B), not a new job.
    actAs($this->ws, $this->tech);
    expect(api('GET', 'jobs?owner=me')->json('data'))->toBe([]);
    $task = api('GET', 'me/tasks')->json('data.0');
    expect($task)->toMatchArray(['title' => 'Site survey for EKA-1', 'from_workflow' => true])
        ->and($task['job']['reference'])->toBe('EKA-1');
    api('PATCH', "job-tasks/{$task['id']}", ['done' => true])->assertOk()->assertJsonPath('data.done', true);
    Notification::assertSentTo($this->supervisor, WorkflowNotice::class, fn (WorkflowNotice $n): bool => $n->lines === ['Survey done for EKA-1: please quote.']);
});

it('refuses broken workflows and keeps switching on to admins', function (): void {
    actAs($this->ws, $this->owner);
    $wf = newWorkflow(['name' => 'Broken']);
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [
        ['id' => 'a', 'type' => 'trigger', 'event' => 'job.created', 'next' => 'b'],
        ['id' => 'b', 'type' => 'message', 'to' => 'client', 'text' => 'hi', 'next' => 'c'],
        ['id' => 'c', 'type' => 'message', 'to' => 'client', 'text' => 'again', 'next' => 'b'],
    ]]])->assertUnprocessable()->assertJsonPath('detail', 'Step “b” leads back to itself. Workflows run forward only.');
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [['id' => 'b', 'type' => 'message', 'to' => 'client', 'text' => 'hi']]]])
        ->assertUnprocessable()->assertJsonFragment(['detail' => 'A workflow needs exactly one trigger: what starts it.']);
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [['id' => 'a', 'type' => 'trigger', 'event' => 'job.created', 'next' => 'zzz']]]])->assertUnprocessable();

    actAs($this->ws, $this->supervisor);
    expect(api('GET', 'workflows')->json('data'))->toHaveCount(1);
    api('PUT', "workflows/{$wf['id']}/draft", ['definition' => ['steps' => [['id' => 'a', 'type' => 'trigger', 'event' => 'job.created']]]])->assertForbidden();
    api('POST', "workflows/{$wf['id']}/publish")->assertForbidden();
    actAs($this->ws, $this->tech);
    api('GET', "workflows/{$wf['id']}")->assertOk()->assertJsonPath('data.can', ['manage' => false, 'publish' => false, 'suggest' => true, 'lock' => false]);
    actAs($this->ws, $this->ws->addMember('guest_client', 'Ekasi iT Solutions'));
    api('GET', "workflows/{$wf['id']}")->assertNotFound();
    actAs($this->ws, $this->owner);
    api('POST', 'workflows', ['name' => 'For everyone'])->assertForbidden();

    $other = Workspace::create('Other Group');
    $other->within(fn () => expect(DB::table('wf_workflows')->count())->toBe(0));
});
