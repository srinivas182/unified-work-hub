<?php

declare(strict_types=1);

use App\Support\Tenancy\MissingTenantContext;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\Models\TenancyProbe;

/*
 * Proves both isolation layers: the Eloquent global scope (application) and
 * PostgreSQL row-level security (database). Tests run as uwh_app, which cannot
 * bypass row-level security. Raw DB::table() queries skip the Eloquent scope,
 * so they show what the database alone enforces.
 */

beforeEach(function (): void {
    $this->tenancy = app(TenantContextManager::class);

    $this->gatsheni = (string) Str::uuid7();
    $this->ekasi = (string) Str::uuid7();
    $this->julocode = (string) Str::uuid7();
    $this->otherGroup = (string) Str::uuid7();
    $this->otherCompany = (string) Str::uuid7();

    $this->tenancy->run(new TenantContext($this->gatsheni, [$this->ekasi]), fn () => TenancyProbe::create(['label' => 'ekasi job']));
    $this->tenancy->run(new TenantContext($this->gatsheni, [$this->julocode]), fn () => TenancyProbe::create(['label' => 'julocode job']));
    $this->tenancy->run(new TenantContext($this->otherGroup, [$this->otherCompany]), fn () => TenancyProbe::create(['label' => 'other customer']));
});

it('runs tests as a role that cannot bypass row-level security', function (): void {
    $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

    expect($role->rolsuper)->toBeFalse()->and($role->rolbypassrls)->toBeFalse();
});

it('returns no rows without a tenant context, at both layers', function (): void {
    expect(TenancyProbe::count())->toBe(0)
        ->and(DB::table('tenancy_probes')->count())->toBe(0);
});

it('limits reads to the companies in the context', function (): void {
    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi]));

    expect(TenancyProbe::pluck('label')->all())->toBe(['ekasi job'])
        ->and(DB::table('tenancy_probes')->pluck('label')->all())->toBe(['ekasi job']);

    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi, $this->julocode]));

    expect(TenancyProbe::orderBy('label')->pluck('label')->all())->toBe(['ekasi job', 'julocode job'])
        ->and(DB::table('tenancy_probes')->count())->toBe(2);
});

it('never shows another customer group, even when asked for its rows directly', function (): void {
    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi, $this->otherCompany]));

    expect(DB::table('tenancy_probes')->where('group_id', $this->otherGroup)->count())->toBe(0)
        ->and(TenancyProbe::withoutGlobalScopes()->where('label', 'other customer')->exists())->toBeFalse();
});

it('rejects writing a row into another group at the database', function (): void {
    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi]));

    expect(fn () => DB::transaction(fn () => DB::table('tenancy_probes')->insert([
        'id' => (string) Str::uuid7(),
        'group_id' => $this->otherGroup,
        'company_id' => $this->ekasi,
        'label' => 'smuggled',
    ])))->toThrow(QueryException::class, 'row-level security');
});

it('rejects writing a row into a company outside the context at the database', function (): void {
    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi]));

    expect(fn () => DB::transaction(fn () => DB::table('tenancy_probes')->insert([
        'id' => (string) Str::uuid7(),
        'group_id' => $this->gatsheni,
        'company_id' => $this->julocode,
        'label' => 'wrong company',
    ])))->toThrow(QueryException::class, 'row-level security');
});

it('stamps group and company on new records from the context', function (): void {
    $probe = $this->tenancy->run(
        new TenantContext($this->gatsheni, [$this->ekasi]),
        fn () => TenancyProbe::create(['label' => 'stamped']),
    );

    expect($probe->group_id)->toBe($this->gatsheni)->and($probe->company_id)->toBe($this->ekasi);
});

it('refuses to write without a tenant context', function (): void {
    TenancyProbe::create(['label' => 'orphan']);
})->throws(MissingTenantContext::class);

it('refuses to guess the company when several are in scope', function (): void {
    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi, $this->julocode]));

    TenancyProbe::create(['label' => 'ambiguous']);
})->throws(MissingTenantContext::class);

it('restores the previous context after running a callback', function (): void {
    $outer = new TenantContext($this->gatsheni, [$this->ekasi]);
    $this->tenancy->set($outer);

    $this->tenancy->run(new TenantContext($this->otherGroup, [$this->otherCompany]), fn () => null);

    expect($this->tenancy->current())->toBe($outer)
        ->and(DB::selectOne("select current_setting('app.group_id', true) as g")->g)->toBe($this->gatsheni);
});

it('clears the database session settings', function (): void {
    $this->tenancy->set(new TenantContext($this->gatsheni, [$this->ekasi]));
    $this->tenancy->clear();

    expect($this->tenancy->has())->toBeFalse()
        ->and(DB::table('tenancy_probes')->count())->toBe(0);
});
