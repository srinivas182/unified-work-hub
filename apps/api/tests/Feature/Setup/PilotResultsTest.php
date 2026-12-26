<?php

declare(strict_types=1);

use App\Modules\Setup\Models\Baseline;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 50 (ADR-0143): results against the baseline; the pilot results report shared with Muzi.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $ekasi = $this->ekasi;
    $this->ws->within(function () use ($ekasi): void {
        $at = fn (string $d) => Carbon::parse($d, 'Africa/Johannesburg');
        Baseline::create(['company_id' => $ekasi, 'kind' => 'before', 'values' => ['enquiries_per_week' => 35, 'jobs_done_per_week' => 28, 'late_percent' => 30, 'approval_days' => 4, 'first_reply_hours' => 6, 'admin_hours_per_week' => 18], 'taken_at' => $at('2027-03-30')]);
        Baseline::create(['company_id' => $ekasi, 'kind' => 'measured', 'values' => ['jobs_created_7d' => 33, 'jobs_done_7d' => 27, 'late_percent' => 25, 'inbox_waiting_over_day' => 4, 'jobs_overdue' => 6], 'taken_at' => $at('2027-04-05')]);
        Baseline::create(['company_id' => $ekasi, 'kind' => 'measured', 'values' => ['jobs_created_7d' => 38, 'jobs_done_7d' => 31, 'late_percent' => 12, 'inbox_waiting_over_day' => 1, 'jobs_overdue' => 2, 'approval_wait_days' => 0.6], 'taken_at' => $at('2027-04-26')]);
    });
});

it('compares the starting point with what was measured and answered at the end', function (): void {
    actAs($this->ws, $this->ws->owner);
    api('PUT', "setup/results/{$this->ekasi}/after", ['values' => ['recommend' => 11]])->assertStatus(422);
    api('PUT', "setup/results/{$this->ekasi}/after", ['values' => ['admin_hours_per_week' => 10, 'approval_days' => 1, 'first_reply_hours' => 1.5, 'recommend' => 9,
        'changed' => 'Nobody asks “who is on this job?” any more.']])->assertOk();

    $page = api('GET', 'setup/results')->assertOk();
    $ekasi = collect($page->json('data'))->firstWhere('company_id', $this->ekasi);
    $by = collect($ekasi['compare'])->keyBy('key');
    expect($ekasi)->toMatchArray(['go_live_on' => '2027-04-05', 'latest_on' => '2027-04-26', 'weeks' => 3, 'improved' => 6, 'compared' => 6])
        ->and($by['late_percent'])->toMatchArray(['before' => 30, 'now' => 12, 'source' => 'measured', 'better' => true, 'change_percent' => -60])
        ->and($by['jobs_done_per_week'])->toMatchArray(['before' => 28, 'now' => 31, 'better' => true])
        ->and($by['admin_hours_per_week'])->toMatchArray(['before' => 18, 'now' => 10, 'source' => 'answered', 'better' => true])
        ->and($by['approval_days'])->toMatchArray(['now' => 1, 'source' => 'answered'])
        ->and(array_column($ekasi['trend'], 'late_percent'))->toBe([25, 12])
        ->and($ekasi['after']['changed'])->toBe('Nobody asks “who is on this job?” any more.')
        ->and(collect($page->json('questions'))->pluck('key')->all())->toBe(['first_reply_hours', 'approval_days', 'admin_hours_per_week', 'recommend']);

    $pdf = $this->withHeader('Origin', $this->origin)->get($this->ws->url('setup/results/pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');
});

it('shows results only to people who can set the company up', function (): void {
    $sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $sipho);
    expect(api('GET', 'setup/results')->json('data'))->toBe([]);
    api('PUT', "setup/results/{$this->ekasi}/after", ['values' => ['recommend' => 9]])->assertForbidden();
    $other = Workspace::create('Mzansi Bank');
    expect($other->within(fn () => Baseline::query()->count()))->toBe(0);
});
