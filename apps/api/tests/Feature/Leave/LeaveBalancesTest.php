<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 26A (ADR-0063): leave types with the BCEA built in, balances from
 * each person's start date, and day counting that skips weekends, public
 * holidays and company days off.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julo = $this->ws->companyId('Julocode');
    $this->hr = $this->ws->addMember('hr', 'Ekasi iT Solutions');
    $this->manager = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->lerato = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->hr);
    $this->thaboRecord = leaveRecord($this, $this->thabo->id, 'Thabo Khumalo', '2026-01-05', $this->manager->id);
    $this->leratoRecord = leaveRecord($this, $this->lerato->id, 'Lerato Mokoena', '2026-12-01', $this->manager->id);
    $this->types = collect(api('GET', "leave/settings?company_id={$this->ekasi}")->assertOk()->json('data.types'))->keyBy('kind');
});

afterEach(fn () => Carbon::setTestNow());

function leaveRecord(object $t, string $userId, string $name, string $start, ?string $manager): string
{
    $id = api('POST', 'staff', ['company_id' => $t->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => $start, 'manager_id' => $manager])->assertCreated()->json('data.record.id');
    $t->ws->within(fn () => DB::table('staff_records')->where('id', $id)->update(['user_id' => $userId]));

    return $id;
}

it('starts every company with BCEA leave types and keeps them at least the legal minimum', function (): void {
    expect($this->types->keys()->all())->toBe(['annual', 'sick', 'family', 'parental', 'unpaid'])
        ->and($this->types['annual']['rule'])->toContain('3 weeks a year')
        ->and($this->types['parental']['rule'])->toContain('4 months and 10 days');

    api('PUT', "leave/types/{$this->types['annual']['id']}", ['weeks_per_cycle' => 2])->assertStatus(422)
        ->assertJsonPath('errors.weeks_per_cycle.0', 'Annual leave can’t be less than 3 weeks a year (the BCEA minimum).');
    api('PUT', "leave/types/{$this->types['annual']['id']}", ['weeks_per_cycle' => 4])->assertOk()->assertJsonPath('data.weeks_per_cycle', 4);
    api('POST', 'leave/types', ['company_id' => $this->ekasi, 'name' => 'Study leave', 'days_per_cycle' => 5])->assertCreated()->assertJsonPath('data.rule', '5 days every year; paid.');
    api('PUT', 'leave/settings/work-days', ['company_id' => $this->ekasi, 'work_days' => [1, 2, 3, 4, 5, 6]])->assertOk()->assertJsonPath('data.work_days', [1, 2, 3, 4, 5, 6]);

    actAs($this->ws, $this->thabo);
    api('GET', "leave/settings?company_id={$this->ekasi}")->assertForbidden();
    api('PUT', "leave/types/{$this->types['annual']['id']}", ['weeks_per_cycle' => 10])->assertForbidden();
});

it('works out balances from each person’s start date by the BCEA rules', function (): void {
    actAs($this->ws, $this->thabo);
    $mine = api('GET', 'leave/me')->assertOk()->json('data');
    $b = collect($mine['balances'])->keyBy('kind');
    // Started 5 Jan 2026: 11 months earned of 15 annual days, full sick and family leave.
    expect($mine['record']['name'])->toBe('Thabo Khumalo')
        ->and($b['annual'])->toMatchArray(['available' => 13.75, 'entitlement' => 15, 'earned' => 13.75])
        ->and($b['annual']['next_earning'])->toBe(['date' => '2027-01-05', 'days' => 1.25])
        ->and($b['sick'])->toMatchArray(['available' => 30, 'entitlement' => 30])
        ->and($b['family']['available'])->toEqual(3)
        ->and($b['parental']['tracked'])->toBeFalse()
        ->and($mine['holidays'][0]['name'])->toBe('Human Rights Day');

    // Started 1 Dec 2026: sick leave builds up at 1 day per 26 worked; family leave after 4 months.
    actAs($this->ws, $this->lerato);
    $b = collect(api('GET', 'leave/me')->json('data.balances'))->keyBy('kind');
    expect($b['sick']['available'])->toEqual(0)->and($b['sick']['note'])->toContain('21 so far')
        ->and($b['family']['available'])->toEqual(0)->and($b['family']['note'])->toBe('Available from 1 Apr 2027, after 4 months.');
});

it('counts only working days, skipping public holidays and company days off, with half days', function (): void {
    api('POST', 'leave/closed-days', ['company_id' => $this->ekasi, 'date' => '2026-12-24', 'name' => 'Office closed'])->assertCreated();
    actAs($this->ws, $this->thabo);
    $c = api('POST', 'leave/count', ['type_id' => $this->types['annual']['id'], 'from' => '2026-12-21', 'to' => '2027-01-01'])->assertOk()->json('data');
    expect($c['days'])->toEqual(7)
        ->and(collect($c['excluded'])->pluck('date')->all())->toBe(['2026-12-24', '2026-12-25', '2027-01-01'])
        ->and($c['summary'])->toBe('This takes 7 days of Annual leave. 3 days aren’t counted (public holidays or company days off). You’ll have 6.75 days left.');

    $half = api('POST', 'leave/count', ['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-12', 'end_half' => true])->json('data');
    expect($half['days'])->toEqual(1.5);

    $sick = api('POST', 'leave/count', ['type_id' => $this->types['sick']['id'], 'from' => '2027-01-11', 'to' => '2027-01-13'])->json('data');
    expect($sick['note_needed'])->toBeTrue();

    $tooMuch = api('POST', 'leave/count', ['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-02-12'])->json('data');
    expect($tooMuch['enough'])->toBeFalse()->and($tooMuch['summary'])->toContain('more than you have');
});

it('lets HR correct a balance and set someone’s working days; managers see their team, staff only themselves', function (): void {
    api('POST', "leave/people/{$this->leratoRecord}/adjustments", ['type_id' => $this->types['annual']['id'], 'days' => 2, 'reason' => 'Days brought from her last job'])->assertOk();
    $r = api('PUT', "leave/people/{$this->leratoRecord}/work-days", ['work_days' => [1, 2, 3]])->assertOk()->json('data');
    $b = collect($r['balances'])->keyBy('kind');
    expect($b['annual']['adjusted'])->toEqual(2)->and($b['annual']['entitlement'])->toEqual(9)
        ->and($b['family']['note'])->toBe('Available from 1 Apr 2027, after 4 months.');

    actAs($this->ws, $this->manager);
    expect(collect(api('GET', "leave/team?company_id={$this->ekasi}")->assertOk()->json('data.people'))->pluck('name')->all())->toBe(['Lerato Mokoena', 'Thabo Khumalo']);
    api('POST', "leave/people/{$this->leratoRecord}/adjustments", ['type_id' => $this->types['annual']['id'], 'days' => 5, 'reason' => 'Bonus days'])->assertForbidden();

    actAs($this->ws, $this->thabo);
    expect(collect(api('GET', "leave/team?company_id={$this->ekasi}")->json('data.people'))->pluck('name')->all())->toBe(['Thabo Khumalo']);
    api('POST', 'leave/count', ['staff_record_id' => $this->leratoRecord, 'type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-11'])->assertNotFound();
});

it('keeps leave inside its company and workspace', function (): void {
    actAs($this->ws, $this->dev);
    api('GET', "leave/team?company_id={$this->ekasi}")->assertForbidden();
    api('GET', "leave/settings?company_id={$this->ekasi}")->assertForbidden();
    api('POST', 'leave/count', ['staff_record_id' => $this->thaboRecord, 'type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-11'])->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    api('GET', "leave/team?company_id={$this->ekasi}")->assertForbidden();
    api('PUT', "leave/types/{$this->types['annual']['id']}", ['weeks_per_cycle' => 9])->assertNotFound();
    api('POST', "leave/people/{$this->thaboRecord}/adjustments", ['type_id' => $this->types['annual']['id'], 'days' => 5, 'reason' => 'x x x'])->assertNotFound();
});
