<?php

declare(strict_types=1);

use App\Modules\Targets\Contracts\WorkingTime;
use App\Modules\Targets\Notifications\TimeTargetAlert;
use App\Modules\Targets\Support\SouthAfricanHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->tech->forceFill(['name' => 'Sipho'])->save();
});

function sast(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'Africa/Johannesburg');
}

it('knows South African public holidays, including Easter and the Sunday rule', function (): void {
    $y2026 = SouthAfricanHolidays::for(2026);
    expect($y2026)->toHaveKeys(['2026-04-03', '2026-04-06', '2026-08-10', '2026-12-16'])
        ->and($y2026['2026-04-03'])->toBe('Good Friday')
        ->and($y2026['2026-08-10'])->toBe('National Women’s Day (observed)');
    expect(SouthAfricanHolidays::for(2024))->toHaveKey('2024-05-29'); // declared election day
    expect(SouthAfricanHolidays::for(2027)['2027-03-26'])->toBe('Good Friday');
});

it('counts working time across evenings, weekends and public holidays', function (): void {
    $this->ws->within(function (): void {
        $time = app(WorkingTime::class);
        // Friday 16:00 + 2 working hours = Monday 09:00.
        expect(CarbonImmutable::instance($time->addMinutes($this->ekasi, sast('2027-03-05 16:00'), 120))->setTimezone('Africa/Johannesburg')->format('D H:i'))->toBe('Mon 09:00');
        // Thursday 16:00 before Easter + 2 h skips Good Friday, the weekend and Family Day: Tuesday 09:00.
        expect(CarbonImmutable::instance($time->addMinutes($this->ekasi, sast('2027-03-25 16:00'), 120))->setTimezone('Africa/Johannesburg')->format('D j M H:i'))->toBe('Tue 30 Mar 09:00');
        expect($time->minutesBetween($this->ekasi, sast('2027-03-05 16:00'), sast('2027-03-08 09:00')))->toBe(120);
    });

    // A company can have its own hours (Saturday mornings) and closed days.
    actAs($this->ws, $this->owner);
    $week = ['1' => [['08:00', '17:00']], '2' => [['08:00', '17:00']], '3' => [['08:00', '17:00']], '4' => [['08:00', '17:00']], '5' => [['08:00', '17:00']], '6' => [['08:00', '12:00']], '7' => []];
    api('PUT', 'time-targets/hours', ['company_id' => $this->ekasi, 'week' => $week, 'public_holidays' => true, 'closed_days' => ['2027-12-24']])
        ->assertOk()->assertJsonPath('data.inherited', false)->assertJsonPath('data.week.6.0', ['08:00', '12:00']);
    api('PUT', 'time-targets/hours', ['company_id' => $this->ekasi, 'week' => ['1' => [['17:00', '08:00']]], 'public_holidays' => true])->assertUnprocessable();
    $this->ws->within(fn () => expect(CarbonImmutable::instance(app(WorkingTime::class)->addMinutes($this->ekasi, sast('2027-03-05 16:00'), 120))->setTimezone('Africa/Johannesburg')->format('D H:i'))->toBe('Sat 09:00'));

    actAs($this->ws, $this->tech);
    api('PUT', 'time-targets/hours', ['company_id' => $this->ekasi, 'week' => $week, 'public_holidays' => true])->assertForbidden();
    api('GET', 'time-targets/holidays?year=2027')->assertOk()->assertJsonFragment(['date' => '2027-04-27', 'name' => 'Freedom Day']);
});

it('reminds, warns, then escalates a stalled job on its own, with a summary', function (): void {
    $this->travelTo(sast('2027-03-01 08:00'));
    actAs($this->ws, $this->owner);
    api('POST', 'time-targets/rules', [
        'company_id' => $this->ekasi, 'name' => 'Urgent jobs', 'priority' => 'urgent', 'respond_minutes' => 30, 'resolve_minutes' => 240,
        'pause_statuses' => ['waiting'], 'remind_at' => 50, 'warn_at' => 75,
        'escalation' => [
            ['after_minutes' => 0, 'to' => [['kind' => 'owner'], ['kind' => 'role', 'role' => 'supervisor']]],
            ['after_minutes' => 120, 'to' => [['kind' => 'role', 'role' => 'company_owner']]],
            ['after_minutes' => 480, 'to' => [['kind' => 'role', 'role' => 'group_owner']]],
        ],
    ])->assertCreated();

    actAs($this->ws, $this->supervisor);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server room Wi-Fi down', 'priority' => 'urgent', 'owner_id' => $this->tech->id])->assertCreated()->json('data');
    $clocks = api('GET', "jobs/{$job['id']}/time-targets")->assertOk()->json('data');
    expect(array_column($clocks, 'kind'))->toBe(['respond', 'resolve'])
        ->and(sast('2027-03-01 12:00')->utc()->eq(CarbonImmutable::parse($clocks[1]['due_at'])))->toBeTrue();

    // Picked up: the "respond" clock is met; the "resolve" clock keeps running.
    api('PATCH', "jobs/{$job['id']}", ['status' => 'in-progress'])->assertOk();

    $this->travelTo(sast('2027-03-01 10:01'));
    $this->artisan('targets:check')->assertSuccessful();
    Notification::assertSentTo($this->tech, TimeTargetAlert::class, fn (TimeTargetAlert $n): bool => $n->stage === 'reminder');

    $this->travelTo(sast('2027-03-01 11:01'));
    $this->artisan('targets:check')->assertSuccessful();
    Notification::assertSentTo($this->supervisor, TimeTargetAlert::class, fn (TimeTargetAlert $n): bool => $n->stage === 'warning');

    $this->travelTo(sast('2027-03-01 12:01'));
    $this->artisan('targets:check')->assertSuccessful();
    Notification::assertSentTo($this->supervisor, TimeTargetAlert::class, function (TimeTargetAlert $n): bool {
        return $n->stage === 'escalation'
            && str_contains($n->summary[0], 'is 1 min over its 4 h time target')
            && str_contains($n->summary[1], 'Priority: Urgent. Status: In progress. Owner: Sipho.');
    });
    Notification::assertNotSentTo($this->owner, TimeTargetAlert::class);

    // Two working hours over: the company owner. Overnight doesn't count.
    $this->travelTo(sast('2027-03-01 14:01'));
    $this->artisan('targets:check')->assertSuccessful();
    Notification::assertSentTo($this->owner, TimeTargetAlert::class, fn (TimeTargetAlert $n): bool => $n->stage === 'escalation');
    Notification::assertNotSentTo($this->ws->owner, TimeTargetAlert::class);
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->where('type', 'time_target_escalated'))->toHaveCount(2);

    $clocks = api('GET', "jobs/{$job['id']}/time-targets")->json('data');
    expect($clocks[0])->toMatchArray(['kind' => 'respond', 'stage' => 'met'])
        ->and($clocks[1])->toMatchArray(['kind' => 'resolve', 'stage' => 'over', 'escalation_level' => 2]);

    // Done: the clock stops; nothing more is sent.
    api('PATCH', "jobs/{$job['id']}", ['status' => 'done'])->assertOk();
    expect(api('GET', "jobs/{$job['id']}/time-targets")->json('data.1.stage'))->toBe('missed');
    $this->travelTo(sast('2027-03-03 12:00'));
    $this->artisan('targets:check')->assertSuccessful();
    Notification::assertNotSentTo($this->ws->owner, TimeTargetAlert::class);
});

it('stops the clock while waiting for the client', function (): void {
    $this->travelTo(sast('2027-03-01 08:00'));
    actAs($this->ws, $this->owner);
    api('POST', 'time-targets/rules', ['name' => 'Everything', 'company_id' => $this->ekasi, 'resolve_minutes' => 120, 'pause_statuses' => ['waiting'], 'remind_at' => 50, 'warn_at' => 75])->assertCreated();
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Printer', 'owner_id' => $this->tech->id])->json('data');

    $this->travelTo(sast('2027-03-01 09:00'));
    api('PATCH', "jobs/{$job['id']}", ['status' => 'waiting'])->assertOk();
    $this->travelTo(sast('2027-03-02 15:00'));
    $this->artisan('targets:check')->assertSuccessful();
    $clock = api('GET', "jobs/{$job['id']}/time-targets")->json('data.0');
    expect($clock)->toMatchArray(['used_minutes' => 60, 'paused' => true, 'stage' => 'on_track']);

    api('PATCH', "jobs/{$job['id']}", ['status' => 'in-progress'])->assertOk();
    expect(CarbonImmutable::parse(api('GET', "jobs/{$job['id']}/time-targets")->json('data.0.due_at'))->eq(sast('2027-03-02 16:00')->utc()))->toBeTrue();
});

it('lets only admins change time targets, and group admins set group-wide ones', function (): void {
    actAs($this->ws, $this->supervisor);
    api('POST', 'time-targets/rules', ['name' => 'X', 'company_id' => $this->ekasi, 'resolve_minutes' => 60, 'remind_at' => 50, 'warn_at' => 75])->assertForbidden();
    actAs($this->ws, $this->owner);
    api('POST', 'time-targets/rules', ['name' => 'Group', 'resolve_minutes' => 60, 'remind_at' => 50, 'warn_at' => 75])->assertForbidden();
    api('POST', 'time-targets/rules', ['name' => 'Bad', 'company_id' => $this->ekasi, 'resolve_minutes' => 60, 'remind_at' => 80, 'warn_at' => 75])->assertUnprocessable();
    actAs($this->ws, $this->ws->owner);
    $rule = api('POST', 'time-targets/rules', ['name' => 'Group default', 'resolve_minutes' => 1440, 'remind_at' => 50, 'warn_at' => 75])->assertCreated()->json('data');
    expect($rule['escalation'][2]['to'][0])->toBe(['kind' => 'role', 'role' => 'group_owner']);
    expect(api('GET', 'time-targets/rules')->json('data'))->toHaveCount(1);

    $other = Workspace::create('Other Group');
    $other->within(fn () => expect(DB::table('target_rules')->count())->toBe(0));
});
