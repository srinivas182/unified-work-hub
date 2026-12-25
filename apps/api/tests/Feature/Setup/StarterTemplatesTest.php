<?php

declare(strict_types=1);

use App\Modules\Compliance\Library;
use App\Support\Packs\PackShape;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 44C (ADR-0126): starter templates for five more industries. Each is
 * picked from a description, switches on what the industry uses, and adds its
 * ready-made compliance checks.
 */

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
});

dataset('industries', [
    'retail' => ['We run three clothing stores in Soweto and Alex with a storeroom at each branch.', 'retail', 'task', ['stock', 'purchasing', 'compliance'],
        ['Store opening', 'Fire equipment', 'First aid box']],
    'hospitality' => ['A restaurant and bar in Maboneng with a busy kitchen, and we cater for events.', 'hospitality', 'task', ['bookings', 'stock', 'compliance'],
        ['Fridge and freezer temperatures', 'Kitchen closing clean', 'Fire equipment', 'First aid box']],
    'healthcare' => ['A family GP practice with two doctors and a nurse; patients book appointments.', 'healthcare', 'job', ['bookings', 'compliance'],
        ['Medicine fridge (cold chain)', 'Infection control', 'Fire equipment', 'First aid box']],
    'education' => ['An ECD centre and preschool in Tembisa with 80 learners and 9 teachers.', 'education', 'task', ['compliance', 'desk'],
        ['School grounds safety', 'Fire equipment', 'First aid box']],
    'manufacturing' => ['A steel fabrication workshop and factory making gates and burglar bars.', 'manufacturing', 'work order', ['stock', 'purchasing', 'assets', 'compliance'],
        ['Machine guards and lock-out', 'Forklift pre-use check', 'Health and safety walk-through', 'Fire equipment', 'First aid box']],
    // Sprint 45A (ADR-0127): batch 2.
    'wholesale' => ['A wholesale distributor with a warehouse in Germiston supplying spaza shops in bulk.', 'wholesale', 'order', ['stock', 'purchasing', 'delivery', 'compliance'],
        ['Warehouse safety', 'Forklift pre-use check', 'Fire equipment', 'First aid box']],
    'security' => ['Armed response and guarding company with PSIRA-registered guards and CCTV installs.', 'security', 'incident', ['field', 'compliance'],
        ['Guard patrol', 'First aid box', 'Fire equipment']],
    'facilities' => ['Cleaning and facilities management for office parks: janitorial, gardening and building maintenance.', 'facilities', 'work order', ['field', 'assets', 'contracts', 'compliance'],
        ['Cleaning round', 'Chemical and pesticide store', 'Fire equipment', 'First aid box']],
    'agriculture' => ['A citrus farm and orchard near Letsitele with tractors, irrigation and harvest teams.', 'agriculture', 'task', ['stock', 'assets', 'compliance'],
        ['Chemical and pesticide store', 'Forklift pre-use check', 'First aid box', 'Fire equipment']],
    'solar' => ['We install solar panels, inverters and batteries for homes, and issue electrical CoCs.', 'solar', 'install', ['field', 'stock', 'assets', 'compliance'],
        ['Working at heights and electrical (before each install)', 'First aid box', 'Fire equipment']],
]);

it('sets up a company in a new industry from a description', function (string $description, string $pack, string $jobWord, array $modules, array $checks): void {
    $plan = api('POST', 'setup/suggest', ['description' => $description])->assertOk()->json('data');
    expect($plan['pack'])->toBe($pack)->and($plan['wording']['job.singular'] ?? 'job')->toBe($jobWord)
        ->and($plan['checks'])->toBe($checks)->and($plan['not_included'])->toBeString();

    $results = api('POST', 'setup/apply', ['company_id' => $this->co, 'pack' => $plan['pack'], 'wording' => true, 'job_types' => $plan['job_types'],
        'workflows' => array_column($plan['workflows'], 'key'), 'routing_words' => $plan['routing_words']])->assertOk()->json('data');
    expect(collect($results)->every(fn (array $r): bool => $r['done']))->toBeTrue()
        ->and(collect($results)->firstWhere('part', 'checks')['text'])->toBe('Checks ready: '.implode(', ', $checks).'.');

    $mods = collect(api('GET', "companies/{$this->co}/modules")->assertOk()->json('data'))->keyBy('key');
    foreach ($modules as $m) {
        expect($mods[$m]['on'])->toBeTrue("{$m} on");
    }
    expect(collect(api('GET', "compliance/checklists?company_id={$this->co}")->json('data'))->pluck('name')->sort()->values()->all())->toBe(collect($checks)->sort()->values()->all());
    expect(collect(api('GET', "companies/{$this->co}/job-types")->json('data'))->pluck('name')->all())->toContain(...array_column($plan['job_types'], 'name'));

    // Setting up again adds no copies.
    api('POST', 'setup/apply', ['company_id' => $this->co, 'pack' => $pack, 'wording' => true, 'job_types' => [], 'workflows' => [], 'routing_words' => []])->assertOk();
    expect(api('GET', "compliance/checklists?company_id={$this->co}")->json('data'))->toHaveCount(count($checks));
})->with('industries');

it('keeps every built-in pack in shape, with checks that exist in the library', function (): void {
    $packs = (array) config('uwh.industry_packs');
    expect(array_keys($packs))->toContain('retail', 'hospitality', 'healthcare', 'education', 'manufacturing', 'wholesale', 'security', 'facilities', 'agriculture', 'solar')
        ->and(count(array_diff(array_keys($packs), ['general'])))->toBeGreaterThanOrEqual(15); // Sprint 45 done-when: all 15 industries
    foreach ($packs as $key => $pack) {
        expect(PackShape::problems($pack, ['urgent-job', 'whatsapp-enquiry', 'big-quote']))->toBe([], "pack {$key}");
        foreach ((array) ($pack['checks'] ?? []) as $check) {
            expect(Library::CHECKS)->toHaveKey($check);
        }
        if (isset($pack['wording'])) {
            expect(config("uwh.wording_presets.{$pack['wording']}"))->not->toBeNull("wording for {$key}");
        }
    }
});
