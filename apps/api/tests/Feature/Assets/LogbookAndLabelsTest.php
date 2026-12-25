<?php

declare(strict_types=1);

use App\Modules\Assets\Services\Labels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 41C (ADR-0117): the SARS logbook for a tax year, labels with QR
 * codes, finding an asset from a scanned label, and "what I have" for the phone.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-20 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    $this->van = api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Toyota Hilux', 'kind' => 'vehicle', 'registration' => 'CA 123-456',
        'meter_unit' => 'km', 'meter_reading' => 40_000, 'holder_id' => $this->sipho->id])->assertCreated()->json('data');
});

afterEach(fn () => Carbon::setTestNow());

function trip(string $on, string $purpose, int $start, int $end, string $to = 'Midrand', ?string $why = 'Network install'): void
{
    api('POST', 'assets/'.test()->van['id'].'/trips', ['trip_on' => $on, 'from_place' => 'Soweto office', 'to_place' => $to, 'purpose' => $purpose,
        'reason' => $why, 'odometer_start' => $start, 'odometer_end' => $end])->assertCreated();
}

it('builds the SARS logbook for the tax year, with unlogged kilometres counted as private', function (): void {
    actAs($this->ws, $this->sipho);
    trip('2026-02-25', 'business', 39_000, 39_100); // last tax year: left out
    trip('2026-03-02', 'business', 40_000, 40_410);
    trip('2026-03-05', 'private', 40_410, 40_450, 'Maponya Mall', 'Groceries');
    trip('2026-03-09', 'business', 40_600, 40_800, 'Sandton'); // 150 km before it weren't logged

    $y = api('GET', "assets/{$this->van['id']}/logbook?tax_year=2027")->assertOk()->json('data');
    expect($y)->toMatchArray(['from' => '2026-03-01', 'to' => '2027-02-28', 'opening_km' => 40_000, 'closing_km' => 40_800, 'total_km' => 800,
        'business_km' => 610, 'private_km' => 190, 'unlogged_km' => 150, 'business_share' => 76])
        ->and($y['rows'])->toHaveCount(3)
        // Private trips need no details for SARS, so none are shown.
        ->and($y['rows'][1])->toMatchArray(['purpose' => 'private', 'km' => 40, 'from' => null, 'to' => null, 'reason' => null]);

    $csv = api('GET', "assets/{$this->van['id']}/logbook?tax_year=2027&format=csv")->assertOk();
    expect($csv->headers->get('Content-Disposition'))->toContain('logbook-CA-123-456-2027.csv')
        ->and($csv->getContent())->toContain('"2026-03-02","40000","40410","410","Business","Soweto office","Midrand","Network install"')
        ->not->toContain('Maponya');
    $pdf = api('GET', "assets/{$this->van['id']}/logbook?tax_year=2027&format=pdf")->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');
    expect($this->ws->within(fn () => DB::table('audit_events')->where('action', 'assets.logbook.downloaded')->count()))->toBe(2);
    // The current tax year is the default.
    expect(api('GET', "assets/{$this->van['id']}/logbook")->json('data.tax_year'))->toBe(2027);
});

it('keeps the logbook to the driver and the people who look after vehicles', function (): void {
    actAs($this->ws, $this->thabo);
    api('GET', "assets/{$this->van['id']}/logbook")->assertForbidden();
    actAs($this->ws, $this->admin);
    api('GET', "assets/{$this->van['id']}/logbook")->assertOk();
});

it('prints labels whose QR opens the asset, and finds the asset from a scan, a tag or a registration', function (): void {
    $pdf = api('GET', "assets/labels?company_id={$this->ekasi}")->assertOk();
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');

    actAs($this->ws, $this->sipho);
    $link = Labels::link($this->origin, $this->van['id']);
    expect(api('GET', 'assets/lookup?code='.urlencode($link))->assertOk()->json('data.id'))->toBe($this->van['id'])
        ->and(api('GET', 'assets/lookup?code=a-0001')->json('data.tag'))->toBe('A-0001')
        ->and(api('GET', 'assets/lookup?code='.urlencode('ca 123-456'))->json('data.id'))->toBe($this->van['id']);
    api('GET', 'assets/lookup?code=A-9999')->assertNotFound();
});

it('lists what I have for the phone, vehicles first', function (): void {
    api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Laptop', 'kind' => 'it', 'holder_id' => $this->sipho->id])->assertCreated();
    api('POST', 'assets', ['company_id' => $this->ekasi, 'name' => 'Drill', 'kind' => 'tool', 'holder_id' => $this->thabo->id])->assertCreated();
    actAs($this->ws, $this->sipho);
    expect(array_column(api('GET', 'assets/mine')->assertOk()->json('data'), 'name'))->toBe(['Toyota Hilux', 'Laptop']);
});

it('keeps another workspace out of logbooks, labels and lookups', function (): void {
    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $o = fn (string $path) => $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url($path));
    $o("assets/{$this->van['id']}/logbook")->assertNotFound();
    $o('assets/lookup?code='.$this->van['id'])->assertNotFound();
    $o("assets/labels?company_id={$this->ekasi}")->assertForbidden();
    expect($o('assets/mine')->json('data'))->toBe([]);
});
