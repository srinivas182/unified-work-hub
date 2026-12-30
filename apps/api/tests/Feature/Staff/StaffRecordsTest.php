<?php

declare(strict_types=1);

use App\Modules\Identity\Events\InvitationAccepted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 25D (ADR-0061): staff records and onboarding and leaving checklists
 * built on the company's job checklists, with an invite to join.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->hr = $this->ws->addMember('hr', 'Ekasi iT Solutions');
    $this->manager = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->owner);
    $this->checklist = api('POST', 'task-templates', ['company_id' => $this->ekasi, 'name' => 'New technician', 'tasks' => [
        ['title' => 'Order a laptop and cell phone', 'due_days' => -7],
        ['title' => 'Welcome and site tour', 'due_days' => 0],
        ['title' => 'Shadow a site visit', 'due_days' => 3],
        ['title' => 'Read the safety handbook', 'due_days' => 1, 'who' => 'person'],
    ]])->assertCreated()->json('data.id');
});

afterEach(fn () => Carbon::setTestNow());

it('adds a new starter with an onboarding checklist due from the start date, given to the manager, and invites them', function (): void {
    actAs($this->ws, $this->hr);
    $res = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Lerato Mokoena', 'job_title' => 'Field technician', 'department' => 'Support',
        'manager_id' => $this->manager->id, 'start_date' => '2027-01-11', 'work_email' => 'Lerato@ekasi.example', 'first_day_note' => 'Come to reception at 08:00 and ask for Sipho.',
        'checklist_id' => $this->checklist, 'invite' => true])->assertCreated();
    $r = $res->json('data.record');
    expect($r)->toMatchArray(['status' => 'starting', 'invited' => true, 'joined' => false, 'work_email' => 'lerato@ekasi.example'])
        ->and($r['onboarding'])->toMatchArray(['done' => 0, 'total' => 4, 'overdue' => 0])
        ->and($res->json('data.invite.link'))->toContain('invitations/accept');

    $job = $r['onboarding']['job_id'];
    $tasks = $this->ws->within(fn () => DB::table('work_job_tasks')->where('job_id', $job)->orderBy('due_at')->get(['title', 'owner_id', 'due_at']));
    expect($tasks->pluck('owner_id')->unique()->all())->toBe([$this->manager->id])
        ->and(substr((string) $tasks[0]->due_at, 0, 10))->toBe('2027-01-04')
        ->and(substr((string) $tasks[3]->due_at, 0, 10))->toBe('2027-01-14');
    actAs($this->ws, $this->manager);
    expect(api('GET', "jobs/{$job}")->assertOk()->json('data.title'))->toBe('Onboarding: Lerato Mokoena');
    $team = api('GET', 'staff')->assertOk();
    expect($team->json('data.can_manage'))->toBeFalse()->and($team->json('data.records.0.full_name'))->toBe('Lerato Mokoena');
    api('PUT', "staff/{$r['id']}", ['job_title' => 'Boss'])->assertForbidden();

    // They accept: the record links to their account and they see it as theirs.
    $invitation = $this->ws->within(fn () => DB::table('staff_records')->where('id', $r['id'])->value('invitation_id'));
    $lerato = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->ws->within(fn () => event(new InvitationAccepted($this->ws->group->id, $this->ekasi, $invitation, $lerato->id)));
    // Their own task ("the person it's about") moved to them when they joined.
    $mine = $this->ws->within(fn () => DB::table('work_job_tasks')->where('job_id', $job)->where('title', 'Read the safety handbook')->first(['owner_id', 'for_subject']));
    expect($mine->owner_id)->toBe($lerato->id)->and((bool) $mine->for_subject)->toBeFalse();
    actAs($this->ws, $lerato);
    expect(api('GET', 'staff/me')->assertOk()->json('data'))->toMatchArray(['full_name' => 'Lerato Mokoena', 'joined' => true, 'first_day_note' => 'Come to reception at 08:00 and ask for Sipho.']);
    Carbon::setTestNow('2027-01-12 09:00:00');
    expect(api('GET', 'staff/me')->json('data.status'))->toBe('onboarding');
});

it('checks the details and only lets people who keep records add or change them', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'X', 'job_title' => 'Y', 'start_date' => '2027-01-11'])->assertForbidden();
    expect(api('GET', 'staff')->json('data.records'))->toBe([]);

    actAs($this->ws, $this->hr);
    api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Sam', 'job_title' => 'Clerk', 'start_date' => '2027-01-11', 'invite' => true])
        ->assertStatus(422)->assertJsonPath('errors.work_email.0', 'Add a work email or cell number to invite them.');
    api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Sam', 'job_title' => 'Clerk', 'start_date' => '2027-01-11', 'manager_id' => $this->dev->id])
        ->assertStatus(422)->assertJsonPath('errors.manager_id.0', 'Choose a manager who works in this company.');
    $id = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Sam Dube', 'job_title' => 'Clerk', 'start_date' => '2026-06-01', 'work_phone' => '082 555 0101'])
        ->assertCreated()->json('data.record.id');
    expect(api('GET', "staff/{$id}")->json('data'))->toMatchArray(['status' => 'active', 'work_phone' => '+27825550101']);
    $inv = api('POST', "staff/{$id}/invite")->assertOk();
    expect($inv->json('data.invite.whatsapp_url'))->toStartWith('https://wa.me/27825550101');
    api('PUT', "staff/{$id}", ['department' => 'Front desk'])->assertOk()->assertJsonPath('data.department', 'Front desk');

    // Leaving: last day, then a leaving checklist due from it.
    api('POST', "staff/{$id}/leaving", ['end_date' => '2026-01-01'])->assertStatus(422);
    $left = api('POST', "staff/{$id}/leaving", ['end_date' => '2027-01-29', 'checklist_id' => $this->checklist])->assertOk();
    expect($left->json('data'))->toMatchArray(['status' => 'leaving', 'end_date' => '2027-01-29'])->and($left->json('data.leaving.total'))->toBe(4);
    expect(api('GET', 'staff?filter=leaving')->json('data.records.0.id'))->toBe($id);
    $actions = $this->ws->within(fn () => DB::table('audit_events')->where('subject_id', $id)->pluck('action')->all());
    expect($actions)->toContain('staff.record.created', 'staff.record.invited', 'staff.record.updated', 'staff.record.leaving');
});

it('keeps staff records inside their company and workspace', function (): void {
    actAs($this->ws, $this->hr);
    $id = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Lerato Mokoena', 'job_title' => 'Field technician', 'start_date' => '2027-01-11', 'work_email' => 'l@ekasi.example'])
        ->json('data.record.id');

    actAs($this->ws, $this->dev);
    api('GET', "staff/{$id}")->assertNotFound();
    api('PUT', "staff/{$id}", ['job_title' => 'Hacked'])->assertNotFound();
    expect(api('GET', 'staff')->json('data.records'))->toBe([]);

    $other = Workspace::create('Other Group', ['Other Co']);
    $boss = $other->addMember('company_owner', 'Other Co');
    actAs($other, $boss);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    api('GET', "staff/{$id}")->assertNotFound();
    api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'X', 'job_title' => 'Y', 'start_date' => '2027-01-11'])->assertForbidden();
    expect($other->within(fn () => DB::table('staff_records')->count()))->toBe(0);
});

it('links a staff record to someone who already uses the hub, so their leave and payroll work (Sprint 56C)', function (): void {
    actAs($this->ws, $this->owner);
    $r = api('POST', 'staff', ['company_id' => $this->ekasi, 'user_id' => $this->tech->id, 'full_name' => (string) $this->tech->name, 'job_title' => 'Field technician', 'start_date' => '2026-03-01', 'invite' => true])
        ->assertCreated();
    expect($r->json('data.record.joined'))->toBeTrue()->and($r->json('data.invite'))->toBeNull();

    // Once only, and only for people in this company.
    api('POST', 'staff', ['company_id' => $this->ekasi, 'user_id' => $this->tech->id, 'full_name' => 'Again', 'job_title' => 'Tech', 'start_date' => '2026-03-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
    api('POST', 'staff', ['company_id' => $this->ekasi, 'user_id' => $this->dev->id, 'full_name' => 'Dev', 'job_title' => 'Developer', 'start_date' => '2026-03-01'])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);

    // They can now ask for leave.
    actAs($this->ws, $this->tech);
    expect(api('GET', 'leave/me?company_id='.$this->ekasi)->assertOk()->json('data.record'))->not->toBeNull();
});
