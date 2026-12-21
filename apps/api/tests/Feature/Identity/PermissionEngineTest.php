<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Support\Modules\ModuleRegistry;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
});

it('shows a technician only their own company', function (): void {
    $tech = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    actAs($this->ws, $tech);

    $ids = collect($this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toBe([$this->ekasi]);

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->ekasi}/branding"), ['brand_color' => '#112233', 'wording' => []])->assertForbidden();
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->julocode}/branding"), ['brand_color' => '#112233', 'wording' => []])->assertForbidden();
});

it('lets a company admin manage their own company only', function (): void {
    $admin = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    actAs($this->ws, $admin);

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->ekasi}/branding"), ['brand_color' => '#112233', 'wording' => []])->assertOk();
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->julocode}/branding"), ['brand_color' => '#112233', 'wording' => []])->assertForbidden();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('companies'), ['name' => 'New Co'])->assertForbidden();
});

it('gives group executives read-only access to every company', function (): void {
    $exec = $this->ws->addMember('group_executive');
    actAs($this->ws, $exec);

    expect($this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))->json('data'))->toHaveCount(3);
    $this->withHeader('Origin', $this->origin)->patchJson($this->ws->url("companies/{$this->ekasi}"), ['name' => 'Renamed'])->assertForbidden();
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('audit-events'))->assertOk();
});

it('tells the screens what the person may do', function (): void {
    $admin = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    actAs($this->ws, $admin);

    $me = $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->assertOk()->json('data');
    expect($me['permissions']['owner'])->toBeFalse()
        ->and($me['permissions']['group'])->toBe([])
        ->and($me['permissions']['companies'][$this->ekasi])->toContain('organisation.branding.manage', 'identity.person.view-contact')
        ->and($me['permissions']['companies'])->not->toHaveKey($this->julocode)
        ->and($me['memberships'][0]['role_name'])->toBe('Company admin');
});

it('gives the group owner every permission, including ones from new modules', function (): void {
    $owner = app(RoleCatalogue::class)->get(RoleCatalogue::OWNER);
    expect($owner?->permissions)->toEqualCanonicalizing(array_keys(app(ModuleRegistry::class)->permissionDetails()));
});

it('never gives company or guest roles group-wide permissions', function (): void {
    $details = app(ModuleRegistry::class)->permissionDetails();
    foreach (app(RoleCatalogue::class)->all() as $role) {
        if ($role->isGroupLevel()) {
            continue;
        }
        foreach ($role->permissions as $permission) {
            expect($details[$permission]['scope'])->toBe('company', "{$role->key} has {$permission}");
        }
    }
});

it('keeps permission constants in step with the module manifests', function (): void {
    $declared = array_keys(app(ModuleRegistry::class)->permissionDetails());
    foreach ([Permissions::class, App\Modules\Organisation\Permissions::class, App\Modules\Work\Permissions::class] as $class) {
        foreach ((new ReflectionClass($class))->getConstants() as $value) {
            expect($declared)->toContain($value);
        }
    }
});

it('stops people giving roles with more access than they have', function (): void {
    $supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    actAs($this->ws, $supervisor);

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invitations'),
        ['company_id' => $this->ekasi, 'email' => 'a@example.com', 'role' => 'company_admin'])
        ->assertForbidden()->assertJsonPath('detail', 'You can only give roles with access you have yourself.');
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invitations'),
        ['company_id' => $this->ekasi, 'email' => 'b@example.com', 'role' => 'staff'])->assertCreated();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('invitations'),
        ['company_id' => $this->ekasi, 'email' => 'c@example.com', 'role' => 'group_admin'])->assertForbidden();
});

it('locks people to two-step set-up only after the grace period', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    $this->ws->requireTwoFactor(graceDays: 7);

    signInWeb($this->ws, (string) $staff->email)->assertOk()->assertJsonPath('status', 'signed_in');
    $due = $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('me'))->json('data.two_factor_due_at');
    expect($due)->not->toBeNull();

    $this->travel(8)->days();
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))
        ->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/two-factor-setup-required');
});

it('lets group owners set the grace period', function (): void {
    actAs($this->ws, $this->ws->owner);

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('group/security'), ['require_two_factor' => true, 'two_factor_grace_days' => 14])
        ->assertOk()->assertJsonPath('data.two_factor_grace_days', 14)->assertJsonPath('data.require_two_factor', true);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('group/security'), ['require_two_factor' => true, 'two_factor_grace_days' => 90])
        ->assertUnprocessable();
});
