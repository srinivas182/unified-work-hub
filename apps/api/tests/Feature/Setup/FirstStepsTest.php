<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 27C (ADR-0069): a founding firm's first steps, ticked off from what
 * actually happened, with the minutes from setup to each step.
 */
it('ticks off a professional firm’s first steps from what happened, with the minutes taken', function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-01-13 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Mokoena Attorneys', ['Mokoena Inc']);
    $this->origin = 'http://'.$this->ws->host();
    $firm = $this->ws->companyId('Mokoena Inc');
    $partner = $this->ws->addMember('company_owner', 'Mokoena Inc');
    $clerk = $this->ws->addMember('staff', 'Mokoena Inc');
    actAs($this->ws, $partner);

    expect(api('GET', "setup/first-steps?company_id={$firm}")->assertOk()->json('data'))->toMatchArray(['pack' => null, 'done' => 0, 'total' => 4]);
    api('POST', 'setup/apply', ['company_id' => $firm, 'pack' => 'legal', 'wording' => true, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertOk();
    Carbon::setTestNow(Carbon::now()->addMinutes(2));
    $client = api('POST', 'clients', ['name' => 'Thandi Ndlovu', 'emails' => ['thandi@example.invalid'], 'home_company_id' => $firm])->json('data.id');
    $matter = api('POST', 'jobs', ['company_id' => $firm, 'title' => 'Ndlovu v Metro Motors', 'client_id' => $client])->json('data.id');
    Carbon::setTestNow(Carbon::now()->addMinutes(1));
    api('POST', "jobs/{$matter}/key-dates", ['label' => 'Summons', 'kind' => 'court', 'due_on' => '2027-02-01'])->assertCreated();

    $steps = api('GET', "setup/first-steps?company_id={$firm}")->json('data');
    expect($steps)->toMatchArray(['pack' => 'legal', 'done' => 3, 'total' => 5, 'minutes_to_finish' => null])
        ->and(collect($steps['steps'])->pluck('minutes', 'key')->all())->toMatchArray(['setup.company.applied' => 0, 'work.job.created' => 2, 'work.key_date.added' => 3, 'clients.documents.requested' => null]);

    actAs($this->ws, $clerk);
    api('GET', "setup/first-steps?company_id={$firm}")->assertForbidden();
    Carbon::setTestNow();
});
