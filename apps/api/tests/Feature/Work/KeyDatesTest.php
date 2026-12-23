<?php

declare(strict_types=1);

use App\Modules\Work\Notifications\KeyDateComing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 27A (ADR-0067): key dates on jobs (SARS, prescription, court), the
 * list of everything coming up, and reminders days ahead that stop when done.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-15 08:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Mokoena Attorneys', ['Mokoena Inc', 'Mokoena Tax']);
    $this->origin = 'http://'.$this->ws->host();
    $this->firm = $this->ws->companyId('Mokoena Inc');
    $this->partner = $this->ws->addMember('company_owner', 'Mokoena Inc');
    $this->associate = $this->ws->addMember('supervisor', 'Mokoena Inc');
    $this->other = $this->ws->addMember('staff', 'Mokoena Tax');
    actAs($this->ws, $this->partner);
    $this->matter = api('POST', 'jobs', ['company_id' => $this->firm, 'title' => 'Ndlovu v Metro Motors', 'owner_id' => $this->associate->id])->json('data.id');
});

afterEach(fn () => Carbon::setTestNow());

it('works out SARS dates and prescription by the rules, moved off weekends and holidays', function (): void {
    $sars = collect(api('GET', 'key-dates/sars?from=2027-02-01&to=2027-08-31')->assertOk()->json('data'));
    // 7 Feb 2027 is a Sunday: EMP201 is due Friday 5 Feb. 28 Feb is a Sunday: provisional tax by Friday 26 Feb.
    expect($sars->firstWhere('label', 'EMP201 (PAYE, UIF, SDL) for January 2027')['date'])->toBe('2027-02-05')
        ->and($sars->firstWhere('label', 'Provisional tax, second payment (February year-end)')['date'])->toBe('2027-02-26')
        ->and($sars->firstWhere('label', 'Provisional tax, first payment (February year-end)')['date'])->toBe('2027-08-31');
    expect(api('GET', 'key-dates/prescription?kind=debt&from=2024-03-01')->json('data'))->toMatchArray(['date' => '2027-02-28', 'years' => 3])
        ->and(api('GET', 'key-dates/prescription?kind=judgment&from=2024-03-01')->json('data.years'))->toBe(30);
});

it('reminds the owner days ahead, once each, and stops when the date is done', function (): void {
    $d = api('POST', "jobs/{$this->matter}/key-dates", ['label' => 'Plea due', 'kind' => 'court', 'due_on' => '2027-02-18', 'remind_days' => [3, 1]])->assertCreated()->json('data');
    expect($d)->toMatchArray(['days' => 3, 'remind_days' => [3, 1], 'done' => false]);
    api('POST', "jobs/{$this->matter}/key-dates", ['label' => 'Prescription', 'kind' => 'prescription', 'due_on' => '2027-06-30'])->assertCreated()
        ->assertJsonPath('data.remind_days', [14, 3, 1]);

    Artisan::call('work:key-dates');
    Notification::assertSentTo($this->associate, KeyDateComing::class, fn (KeyDateComing $n): bool => $n->days === 3 && str_contains($n->sentence(), 'Plea due is in 3 days'));
    Artisan::call('work:key-dates');
    Notification::assertSentToTimes($this->associate, KeyDateComing::class, 1);

    Carbon::setTestNow(Carbon::parse('2027-02-17 07:00', 'Africa/Johannesburg'));
    Artisan::call('work:key-dates');
    Notification::assertSentToTimes($this->associate, KeyDateComing::class, 2);

    // Done: no more reminders, and it leaves the list of what's coming up.
    api('PATCH', "key-dates/{$d['id']}", ['done' => true])->assertOk()->assertJsonPath('data.done', true);
    $list = api('GET', 'key-dates?from=2027-02-01&to=2027-12-31')->assertOk()->json('data');
    expect(collect($list['dates'])->pluck('label')->all())->toBe(['Prescription'])->and($list['dates'][0]['job']['owner']['id'])->toBe($this->associate->id);
});

it('keeps key dates to people who can see the job, and changes to people who can change it', function (): void {
    api('POST', "jobs/{$this->matter}/key-dates", ['label' => 'Trial', 'kind' => 'court', 'due_on' => '2027-05-04'])->assertCreated();
    actAs($this->ws, $this->other);
    api('GET', "jobs/{$this->matter}/key-dates")->assertNotFound();
    expect(api('GET', 'key-dates?from=2027-01-01&to=2027-12-31')->json('data.dates'))->toBe([]);
    api('POST', "jobs/{$this->matter}/key-dates", ['label' => 'X', 'due_on' => '2027-05-04'])->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    $other->within(fn () => expect(DB::table('work_key_dates')->count())->toBe(0));
});
