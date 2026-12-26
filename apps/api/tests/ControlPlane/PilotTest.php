<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqPilot;
use App\Modules\Hq\Models\HqStaff;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 49B (ADR-0142): weekly check-ins with each company, and fast fixes from pilot feedback.
 */
beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2027-04-12 09:00', 'Africa/Johannesburg'));
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->gatsheni = (string) Str::uuid7();
    $this->bank = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->gatsheni, 'cell_id' => $cell->id, 'slug' => 'gatsheni', 'status' => 'active', 'name' => 'Gatsheni Holdings', 'companies' => 3]);
    DirectoryGroup::create(['group_id' => $this->bank, 'cell_id' => $cell->id, 'slug' => 'mzansi-bank', 'status' => 'active', 'name' => 'Mzansi Bank', 'companies' => 1]);
    DirectoryGroup::query()->whereKey($this->gatsheni)->update(['stage' => 'live', 'went_live_at' => Carbon::parse('2027-04-05 10:00', 'Africa/Johannesburg')]);
    $this->pilotOffset = -1;
});

afterEach(fn () => Carbon::setTestNow());

function pilotStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->pilotOffset % 3])])->assertOk();

    return $staff;
}

function pilotHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('shows each pilot customer’s days live, check-ins due and feedback waiting', function (): void {
    pilotStaff('support');
    pilotHq('POST', 'pilot', ['group_id' => $this->gatsheni, 'contact' => 'Muzi'])->assertCreated();
    HqPilot::query()->whereKey($this->gatsheni)->update(['started_on' => '2027-04-01']);
    // Feedback from the pilot: one waiting more than a day, one fresh, one answered, one from a customer not in the pilot.
    $item = fn (string $group, string $title, string $status, string $at) => HqFeedback::create(['id' => (string) Str::uuid7(), 'group_id' => $group, 'cell' => 'za-1', 'kind' => 'issue', 'title' => $title, 'votes' => 1, 'status' => $status])
        ->forceFill(['created_at' => Carbon::parse($at, 'Africa/Johannesburg')])->save();
    $item($this->gatsheni, 'Invoice PDF shows the wrong logo', 'new', '2027-04-10 15:00');
    $item($this->gatsheni, 'Board slow on phones', 'new', '2027-04-12 08:00');
    $item($this->gatsheni, 'Typo on the leave page', 'done', '2027-04-06 08:00');
    $item($this->bank, 'Not in the pilot', 'new', '2027-04-01 08:00');

    $board = pilotHq('GET', 'pilot')->assertOk()->json('data');
    expect($board['summary'])->toMatchArray(['customers' => 1, 'live' => 1, 'days_live_avg' => 7, 'check_ins_due' => 1, 'feedback_waiting' => 1])
        ->and($board['customers'][0])->toMatchArray(['name' => 'Gatsheni Holdings', 'stage' => 'live', 'went_live_on' => '2027-04-05', 'days_live' => 7,
            'next_check_in' => '2027-04-08', 'check_in_due' => true, 'feedback_open' => 2, 'feedback_waiting' => 1, 'contact' => 'Muzi'])
        ->and(array_column($board['feedback'], 'title'))->toBe(['Invoice PDF shows the wrong logo', 'Board slow on phones'])
        ->and($board['feedback'][0]['waiting'])->toBeTrue();
});

it('records weekly check-ins with health and actions, and ticks actions off', function (): void {
    pilotStaff('support');
    pilotHq('POST', "customers/{$this->gatsheni}/check-ins", ['held_on' => '2027-04-12', 'health' => 'green'])->assertStatus(422); // not in the pilot yet
    pilotHq('POST', 'pilot', ['group_id' => $this->gatsheni])->assertCreated();
    pilotHq('POST', "customers/{$this->gatsheni}/check-ins", ['held_on' => '2027-04-12', 'health' => 'purple'])->assertStatus(422);

    $list = pilotHq('POST', "customers/{$this->gatsheni}/check-ins", ['held_on' => '2027-04-12', 'health' => 'amber', 'notes' => 'Julocode still on WhatsApp groups for quotes.',
        'actions' => [['text' => 'Connect Julocode’s WhatsApp number', 'who' => 'Thabo', 'due' => '2027-04-14'], ['text' => 'Show quotes in the app']]])->assertCreated()->json('data');
    expect($list[0])->toMatchArray(['held_on' => '2027-04-12', 'health' => 'amber', 'recorded_by' => 'Support Person'])
        ->and($list[0]['actions'][0])->toEqual(['text' => 'Connect Julocode’s WhatsApp number', 'who' => 'Thabo', 'due' => '2027-04-14', 'done' => false]);

    pilotHq('PATCH', "check-ins/{$list[0]['id']}/actions/0", ['done' => true])->assertOk();
    pilotHq('PATCH', "check-ins/{$list[0]['id']}/actions/9", ['done' => true])->assertNotFound();
    $row = pilotHq('GET', 'pilot')->json('data.customers.0');
    expect($row)->toMatchArray(['last_check_in' => '2027-04-12', 'next_check_in' => '2027-04-19', 'check_in_due' => false, 'open_actions' => 1])
        ->and($row['health'])->toBe([['on' => '2027-04-12', 'health' => 'amber']])
        ->and(HqAuditEvent::query()->where('action', 'hq.pilot.checked_in')->exists())->toBeTrue()
        ->and(HqAuditEvent::query()->where('action', 'hq.pilot.action_done')->exists())->toBeTrue();
});

it('lets finance see the board but not change it', function (): void {
    pilotStaff('finance');
    pilotHq('GET', 'pilot')->assertOk();
    pilotHq('POST', 'pilot', ['group_id' => $this->gatsheni])->assertForbidden();
    pilotHq('POST', 'pilot', ['group_id' => (string) Str::uuid7()])->assertForbidden();
    pilotStaff('admin');
    pilotHq('POST', 'pilot', ['group_id' => (string) Str::uuid7()])->assertNotFound();
});
