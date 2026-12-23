<?php

declare(strict_types=1);

use App\Modules\Desk\Services\Articles;
use App\Modules\Devices\Notifications\WarrantyEnding;
use App\Modules\Targets\Contracts\TimeTargets;
use App\Modules\Work\Contracts\Jobs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 28C (ADR-0073): IT services pack v2: client devices linked to
 * tickets, support contracts (hours this month, their own time targets),
 * maintenance visits on schedule, warranty reminders, help just for one client.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-03-15 09:00', 'Africa/Johannesburg'));
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->owner = $this->ws->addMember('company_owner', 'Ekasi iT Solutions');
    $this->lead = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->other = $this->ws->addMember('supervisor', 'Julocode');
    actAs($this->ws, $this->owner);
    api('PUT', "companies/{$this->co}/modules/devices", ['on' => true])->assertOk();
    $this->client = api('POST', 'clients', ['name' => 'Umlazi Clinic', 'home_company_id' => $this->co])->json('data.id');
    $this->client2 = api('POST', 'clients', ['name' => 'Sizwe Motors', 'home_company_id' => $this->co])->json('data.id');
});

afterEach(fn () => Carbon::setTestNow());

it('keeps a client’s devices, links them to tickets and shows what happened to each before', function (): void {
    actAs($this->ws, $this->tech);
    $pc = api('POST', "clients/{$this->client}/devices", ['company_id' => $this->co, 'name' => 'Reception PC', 'kind' => 'desktop', 'make_model' => 'Dell OptiPlex 3080',
        'serial' => 'CN-0X1Y2Z', 'site' => 'Front desk', 'used_by' => 'Nomsa', 'warranty_ends_on' => '2027-04-10'])->assertCreated()->json('data');
    expect($pc)->toMatchArray(['name' => 'Reception PC', 'warranty' => 'ending']);
    $printer = api('POST', "clients/{$this->client}/devices", ['company_id' => $this->co, 'name' => 'Back office printer', 'kind' => 'printer'])->json('data');
    $theirs = api('POST', "clients/{$this->client2}/devices", ['company_id' => $this->co, 'name' => 'Workshop laptop', 'kind' => 'laptop'])->json('data');

    $old = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'PC won’t boot', 'client_id' => $this->client])->json('data.id');
    api('POST', "jobs/{$old}/devices", ['device_id' => $pc['id'], 'on' => true])->assertOk();
    $job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'PC very slow', 'client_id' => $this->client])->json('data.id');
    $view = api('GET', "jobs/{$job}/devices")->assertOk()->json('data');
    expect(array_column($view['others'], 'name'))->toBe(['Back office printer', 'Reception PC'])->and($view['linked'])->toBe([]);
    $view = api('POST', "jobs/{$job}/devices", ['device_id' => $pc['id'], 'on' => true])->assertOk()->json('data');
    expect($view['linked'][0]['history'][0]['title'])->toBe('PC won’t boot');
    api('POST', "jobs/{$job}/devices", ['device_id' => $theirs['id'], 'on' => true])->assertUnprocessable();

    $it = api('GET', "clients/{$this->client}/it")->assertOk()->json('data');
    expect(collect($it['devices'])->firstWhere('id', $pc['id'])['tickets'])->toBe(2)->and($it['devices'])->toHaveCount(2);
    api('POST', "jobs/{$job}/devices", ['device_id' => $printer['id'], 'on' => false])->assertOk();
});

it('counts the contract’s hours this month and gives the client’s tickets the contract’s time targets', function (): void {
    $probe = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Probe'])->json('data.id');
    $type = $this->ws->within(fn () => app(Jobs::class)->brief($probe)->typeKey);
    $this->ws->within(fn () => app(TimeTargets::class)->ensureRules($this->co, $type, [['priority' => null, 'respond_minutes' => 480, 'resolve_minutes' => 2880, 'name' => 'Normal']], []));

    actAs($this->ws, $this->lead);
    $c = api('POST', "clients/{$this->client}/contracts", ['company_id' => $this->co, 'plan' => 'Gold', 'monthly_minutes' => 600, 'respond_minutes' => 60,
        'resolve_minutes' => 480, 'after_hours' => true, 'monthly_fee_minor' => 450_000, 'starts_on' => '2027-01-01'])->assertCreated()->json('data');
    expect($c)->toMatchArray(['plan' => 'Gold', 'active' => true, 'used_minutes' => 0, 'over' => false]);

    $job = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Wi-Fi down in the waiting room', 'client_id' => $this->client])->json('data.id');
    $plain = api('POST', 'jobs', ['company_id' => $this->co, 'title' => 'Printer jam', 'client_id' => $this->client2])->json('data.id');
    $clocks = $this->ws->within(fn () => app(TimeTargets::class)->clocksFor([$job, $plain]));
    $minutes = fn (string $id): array => collect($clocks[$id] ?? [])->mapWithKeys(fn ($k) => [$k['kind'] => $k['target_minutes']])->all();
    expect($minutes($job))->toBe(['respond' => 60, 'resolve' => 480])->and($minutes($plain))->toBe(['respond' => 480, 'resolve' => 2880]);

    actAs($this->ws, $this->tech);
    api('PUT', 'time/week/cell', ['company_id' => $this->co, 'date' => '2027-03-15', 'job_id' => $job, 'minutes' => 420])->assertOk();
    api('PUT', 'time/week/cell', ['company_id' => $this->co, 'date' => '2027-03-14', 'job_id' => $job, 'minutes' => 240])->assertOk();
    actAs($this->ws, $this->lead);
    expect(api('GET', "jobs/{$job}/devices")->json('data.contract'))->toMatchArray(['used_minutes' => 660, 'over' => true]);
    api('POST', "clients/{$this->client}/contracts", ['company_id' => $this->co, 'plan' => 'Silver', 'starts_on' => '2027-02-01', 'ends_on' => '2027-01-01'])->assertUnprocessable();
});

it('creates maintenance visits on schedule and reminds before warranties end', function (): void {
    actAs($this->ws, $this->lead);
    api('POST', "clients/{$this->client}/devices", ['company_id' => $this->co, 'name' => 'Server', 'kind' => 'server', 'warranty_ends_on' => '2027-04-14'])->assertCreated();
    api('POST', "clients/{$this->client}/contracts", ['company_id' => $this->co, 'plan' => 'Gold', 'starts_on' => '2027-01-01', 'visit_every_months' => 3,
        'next_visit_on' => '2027-03-15', 'visit_owner_id' => $this->tech->id])->assertCreated();
    Artisan::call('devices:due');
    Artisan::call('devices:due');
    $visits = $this->ws->within(fn () => DB::table('work_jobs')->where('title', 'Maintenance visit: Umlazi Clinic')->get(['client_id', 'owner_id', 'description']));
    expect($visits)->toHaveCount(1)->and($visits[0]->client_id)->toBe($this->client)->and($visits[0]->owner_id)->toBe($this->tech->id)->and($visits[0]->description)->toContain('- Server');
    expect(api('GET', "clients/{$this->client}/it")->json('data.contracts.0.next_visit_on'))->toBe('2027-06-15');
    Notification::assertSentTo($this->lead, WarrantyEnding::class, fn (WarrantyEnding $n): bool => str_contains($n->sentence(), 'Umlazi Clinic’s Server ends in 30 days'));
});

it('shows a help article only to the client it was written for', function (): void {
    actAs($this->ws, $this->owner);
    api('POST', 'desk/setup', ['company_id' => $this->co])->assertOk();
    $a = api('POST', 'desk/articles', ['company_id' => $this->co, 'title' => 'Connecting to the clinic Wi-Fi', 'body' => 'Choose UmlaziClinic-Staff and ask reception for the password.',
        'client_id' => $this->client])->assertCreated()->json('data');
    expect($a['client'])->toBe('Umlazi Clinic');
    api('POST', "desk/articles/{$a['id']}/publish", ['publish' => true])->assertOk();
    $this->ws->within(function () use ($a): void {
        $articles = app(Articles::class);
        expect(array_column($articles->published($this->co, null), 'id'))->not->toContain($a['id'])
            ->and(array_column($articles->forClients($this->co, [$this->client]), 'id'))->toBe([$a['id']])
            ->and($articles->forClients($this->co, [$this->client2]))->toBe([])
            ->and($articles->publicArticle($this->co, $a['id']))->toBeNull();
    });
});

it('keeps client IT to people allowed in the company', function (): void {
    actAs($this->ws, $this->tech);
    api('POST', "clients/{$this->client}/contracts", ['company_id' => $this->co, 'plan' => 'Gold', 'starts_on' => '2027-01-01'])->assertForbidden();
    $pc = api('POST', "clients/{$this->client}/devices", ['company_id' => $this->co, 'name' => 'PC', 'kind' => 'desktop'])->json('data');
    actAs($this->ws, $this->other);
    api('GET', "clients/{$this->client}/it")->assertForbidden();
    actAs($this->ws, $this->ws->owner);
    api('PUT', 'companies/'.$this->ws->companyId('Julocode').'/modules/devices', ['on' => true])->assertOk();
    actAs($this->ws, $this->other);
    expect(api('GET', "clients/{$this->client}/it")->json('data.devices') ?? [])->toBe([]);
    api('PATCH', "devices/{$pc['id']}", ['name' => 'Hacked', 'kind' => 'other'])->assertNotFound();
    $otherWs = Workspace::create('Other Group', ['Other Co']);
    $otherWs->within(fn () => expect(DB::table('devices_devices')->count() + DB::table('devices_contracts')->count())->toBe(0));
});
