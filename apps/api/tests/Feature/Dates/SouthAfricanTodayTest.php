<?php

declare(strict_types=1);

require_once __DIR__.'/../Leave/helpers.php';

use App\Support\Dates\SaDate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * "Today" is the South African date, not the server's UTC date: between 00:00
 * and 02:00 SAST the UTC date is still yesterday.
 */
beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
});

it('gives the South African date, as a plain date', function (): void {
    $this->travelTo('2027-01-31 22:30:00'); // 00:30 on 1 February in Johannesburg
    expect(SaDate::todayString())->toBe('2027-02-01')
        ->and(SaDate::today()->toIso8601String())->toBe('2027-02-01T00:00:00+00:00')
        ->and(SaDate::todayImmutable()->toDateString())->toBe('2027-02-01');
    $this->travelTo('2027-01-31 21:59:00');
    expect(SaDate::todayString())->toBe('2027-01-31');
});

it('shows staff as left from midnight SAST after their last day', function (): void {
    actAs($this->ws, $this->ws->owner);
    $id = api('POST', 'staff', ['company_id' => $this->ekasi, 'full_name' => 'Sipho Dlamini', 'job_title' => 'Technician', 'start_date' => '2026-02-01'])->json('data.record.id');
    api('POST', "staff/{$id}/leaving", ['end_date' => '2027-01-15'])->assertOk();
    $this->travelTo('2027-01-15 22:30:00');
    expect(api('GET', "staff/{$id}")->assertOk()->json('data.status'))->toBe('left');
});

it('counts leave days by the South African date', function (): void {
    actAs($this->ws, $this->ws->owner);
    $thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->ws->addMember('hr', 'Ekasi iT Solutions', $this->ws->owner);
    $record = leaveRecord($this, $thabo->id, 'Thabo Khumalo', '2025-03-01', null);
    $annual = collect(api('GET', "leave/settings?company_id={$this->ekasi}")->json('data.types'))->firstWhere('kind', 'annual');
    $r = api('POST', 'leave/requests', ['staff_record_id' => $record, 'type_id' => $annual['id'], 'from' => '2027-02-01', 'to' => '2027-02-03'])->assertCreated()->json('data');
    expect($r['status'])->toBe('approved');
    actAs($this->ws, $thabo);
    // Cancelling is allowed up to and including the first day, and not after it.
    $this->travelTo('2027-02-01 21:30:00');
    expect(collect(api('GET', "leave/requests?company_id={$this->ekasi}")->json('data.requests'))->firstWhere('id', $r['id'])['can_cancel'])->toBeTrue();
    $this->travelTo('2027-02-01 22:30:00'); // 00:30 on 2 February in Johannesburg
    expect(collect(api('GET', "leave/requests?company_id={$this->ekasi}")->json('data.requests'))->firstWhere('id', $r['id'])['can_cancel'])->toBeFalse();
    api('POST', "leave/requests/{$r['id']}/cancel")->assertStatus(409);
});

it('defaults the books’ “as at” date to the South African date', function (): void {
    $finance = $this->ws->addMember('finance', 'Ekasi iT Solutions');
    actAs($this->ws, $finance);
    api('POST', 'accounting/books', ['company_id' => $this->ekasi, 'industry' => 'services', 'year_end_month' => 2, 'starts_on' => '2026-03-01'])->assertCreated();
    $this->travelTo('2027-01-31 22:30:00');
    api('GET', 'accounting/trial-balance?company_id='.$this->ekasi)->assertOk()->assertJsonPath('data.as_at', '2027-02-01');
});
