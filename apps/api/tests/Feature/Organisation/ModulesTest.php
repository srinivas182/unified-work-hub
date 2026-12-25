<?php

declare(strict_types=1);

require_once __DIR__.'/../Leave/helpers.php';

use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Tests\Support\Workspace;

/*
 * Sprint 26C (ADR-0065): Settings → Modules. What each module does and can
 * see, switching optional modules off per company without losing data,
 * generated settings, and a new module installing with no change to others.
 */
beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->manager = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->nomsa = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
});

it('shows each module in plain words: what it does, what it keeps, what it needs, and if it can be switched off', function (): void {
    actAs($this->ws, $this->owner);
    $mods = collect(api('GET', "companies/{$this->ekasi}/modules")->assertOk()->json('data'))->keyBy('key');

    expect($mods->has('platform'))->toBeFalse()
        ->and($mods['work'])->toMatchArray(['core' => true, 'can_switch_off' => false, 'on' => true])
        ->and($mods['leave'])->toMatchArray(['core' => false, 'can_switch_off' => true, 'on' => true, 'icon' => 'palmtree'])
        ->and($mods['leave']['needs'])->toBe([['key' => 'staff', 'name' => 'Staff', 'on' => true]])
        ->and($mods['staff']['needed_by'])->toBe(['Leave', 'Payroll'])
        ->and($mods['leave']['can_do'][0]['label'])->toBe('Set up leave and see everyone’s balances')
        ->and(collect($mods['leave']['stores'])->firstWhere('what', 'Sick notes (private)')['personal'])->toBeTrue()
        ->and($mods['leave']['settings'][0])->toMatchArray(['key' => 'whos_away', 'type' => 'choice'])
        ->and($mods['leave']['values'])->toBe(['whos_away' => 'everyone']);
    // Optional modules come first (the ones an owner chooses), each group sorted by name.
    expect($mods->values()->takeWhile(fn (array $m): bool => ! $m['core'])->pluck('key')->all())->toBe(['accounting', 'assets', 'devices', 'compliance', 'site', 'contracts', 'delivery', 'developers', 'documents', 'expenses', 'field', 'leave', 'drives', 'bookings', 'payroll', 'property', 'purchasing', 'billing', 'sales', 'desk', 'staff', 'stock', 'time']);
});

it('switches a module off for one company, keeps its data, and switches what it needs back on', function (): void {
    actAs($this->ws, $this->owner);
    leaveRecord($this, $this->thabo->id, 'Thabo Khumalo', '2025-03-01', $this->manager->id);
    api('POST', 'leave/closed-days', ['company_id' => $this->ekasi, 'date' => '2027-12-24', 'name' => 'Office closed'])->assertCreated();

    api('PUT', "companies/{$this->ekasi}/modules/staff", ['on' => false])->assertStatus(409)->assertJsonPath('title', 'Leave and Payroll need Staff');
    api('PUT', "companies/{$this->ekasi}/modules/work", ['on' => false])->assertStatus(409)->assertJsonPath('title', 'Jobs and tasks is always on');
    api('PUT', "companies/{$this->ekasi}/modules/leave", ['on' => false])->assertOk()->assertJsonPath('data.module.on', false);
    api('PUT', "companies/{$this->ekasi}/modules/payroll", ['on' => false])->assertOk();
    api('PUT', "companies/{$this->ekasi}/modules/staff", ['on' => false])->assertOk();

    // Hidden and blocked in Ekasi, still fine in Julocode.
    expect(api('GET', 'me')->json('data.modules_off')[$this->ekasi])->toBe(['bookings', 'compliance', 'contracts', 'delivery', 'developers', 'devices', 'drives', 'expenses', 'field', 'leave', 'payroll', 'property', 'site', 'staff']);
    api('GET', "leave/settings?company_id={$this->ekasi}")->assertForbidden()->assertJsonPath('title', 'Leave is switched off');
    actAs($this->ws, $this->thabo);
    api('GET', 'leave/me')->assertForbidden()->assertJsonPath('detail', 'An owner can switch Leave on in Settings → Modules.');
    actAs($this->ws, $this->dev);
    api('GET', 'leave/me')->assertOk();

    // Back on: Staff comes with it and nothing was lost.
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->ekasi}/modules/leave", ['on' => true])->assertOk()->assertJsonPath('data.also_on', ['Staff']);
    expect(api('GET', "leave/settings?company_id={$this->ekasi}")->assertOk()->json('data.closed_days.0.name'))->toBe('Office closed');
    expect(api('GET', 'me')->json('data.modules_off')[$this->ekasi])->toBe(['bookings', 'compliance', 'contracts', 'delivery', 'developers', 'devices', 'drives', 'expenses', 'field', 'payroll', 'property', 'site']); // Payroll stays off until switched on again
    expect(collect(api('GET', "audit-events?company_id={$this->ekasi}")->json('data'))->pluck('action')->all())
        ->toContain('organisation.module.switched_off', 'organisation.module.switched_on');
});

it('saves settings from the generated form, checks each value, and leave follows them', function (): void {
    actAs($this->ws, $this->owner);
    leaveRecord($this, $this->thabo->id, 'Thabo Khumalo', '2025-03-01', $this->manager->id);
    leaveRecord($this, $this->nomsa->id, 'Nomsa Mahlangu', '2024-07-01', $this->manager->id);
    api('PUT', "companies/{$this->ekasi}/modules/leave/settings", ['values' => ['whos_away' => 'nobody']])->assertStatus(422)
        ->assertJsonPath('errors', ['values.whos_away' => ['Who sees who\'s away: choose one of the options.']]);
    api('PUT', "companies/{$this->ekasi}/modules/leave/settings", ['values' => ['colour' => 'red']])->assertStatus(422);

    // Everyone (the default): Thabo sees Nomsa is away, not which kind of leave.
    actAs($this->ws, $this->nomsa);
    $types = collect(api('GET', 'leave/me')->json('data.types'))->keyBy('kind');
    api('POST', 'leave/requests', ['type_id' => $types['sick']['id'], 'from' => '2027-02-01', 'to' => '2027-02-02'])->assertCreated();
    actAs($this->ws, $this->thabo);
    $month = api('GET', "leave/month?company_id={$this->ekasi}&month=2027-02")->assertOk()->json('data');
    expect(collect($month['people'])->pluck('name')->all())->toContain('Nomsa Mahlangu')
        ->and($month['entries'][0]['type'])->toBe('Away');
    actAs($this->ws, $this->manager);
    expect(api('GET', "leave/month?company_id={$this->ekasi}&month=2027-02")->json('data.entries.0.type'))->toBe('Sick leave');

    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->ekasi}/modules/leave/settings", ['values' => ['whos_away' => 'managers']])->assertOk()->assertJsonPath('data.values.whos_away', 'managers');
    actAs($this->ws, $this->thabo);
    expect(collect(api('GET', "leave/month?company_id={$this->ekasi}&month=2027-02")->json('data.people'))->pluck('name')->all())->toBe(['Thabo Khumalo']);

    // Only people who can change the company switch modules or change settings.
    api('PUT', "companies/{$this->ekasi}/modules/leave", ['on' => false])->assertForbidden();
    api('PUT', "companies/{$this->ekasi}/modules/leave/settings", ['values' => ['whos_away' => 'everyone']])->assertForbidden();
});

it('installs a new module with no change to the others', function (): void {
    $before = array_keys(app(ModuleRegistry::class)->all());
    app()->instance(ModuleRegistry::class, new ModuleRegistry(app_path('Modules'), base_path('tests/Fixtures/Modules')));
    app()->forgetScopedInstances();

    actAs($this->ws, $this->owner);
    $mods = collect(api('GET', "companies/{$this->ekasi}/modules")->assertOk()->json('data'))->keyBy('key');
    expect($mods['notice-board'])->toMatchArray(['name' => 'Notice board', 'on' => true, 'can_switch_off' => true])
        ->and($mods['notice-board']['can_do'])->toBe([['label' => 'Pin notices for everyone', 'sensitive' => false]])
        ->and($mods['notice-board']['values'])->toBe(['days_shown' => 14, 'allow_comments' => true])
        ->and(array_values(array_diff(array_keys(app(ModuleRegistry::class)->all()), $before)))->toBe(['notice-board']);
    api('PUT', "companies/{$this->ekasi}/modules/notice-board/settings", ['values' => ['days_shown' => '30']])->assertOk()->assertJsonPath('data.values.days_shown', 30);
    api('PUT', "companies/{$this->ekasi}/modules/notice-board/settings", ['values' => ['days_shown' => 400]])->assertStatus(422)
        ->assertJsonPath('detail', 'Days a notice stays up: a whole number from 1 to 90.');
    api('PUT', "companies/{$this->ekasi}/modules/notice-board", ['on' => false])->assertOk();
    expect(api('GET', 'me')->json('data.modules_off')[$this->ekasi])->toBe(['bookings', 'compliance', 'contracts', 'delivery', 'developers', 'devices', 'drives', 'expenses', 'field', 'notice-board', 'property', 'site']);
});

it('keeps module switches inside their company and workspace', function (): void {
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->ekasi}/modules/leave", ['on' => false])->assertOk();
    // The Ekasi owner can't switch Julocode's modules.
    api('PUT', "companies/{$this->julocode}/modules/leave", ['on' => false])->assertForbidden();

    $other = Workspace::create('Other Group');
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    actAs($other, $other->owner);
    api('GET', "companies/{$this->ekasi}/modules")->assertForbidden();
    $other->within(fn () => expect(DB::table('organisation_company_modules')->count())->toBe(0));
});
