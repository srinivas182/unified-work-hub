<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
});

function roles(): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->getJson(test()->ws->url('roles'));
}

function createRole(array $data): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->postJson(test()->ws->url('roles'), $data);
}

it('lists built-in roles and every permission in plain language', function (): void {
    actAs($this->ws, $this->ws->owner);

    $body = roles()->assertOk()->json();
    expect(collect($body['data']['system'])->pluck('key'))->toContain('group_owner', 'supervisor', 'guest_client')
        ->and(collect($body['permissions'])->firstWhere('key', 'identity.person.view-contact'))
        ->toMatchArray(['label' => 'See people’s email addresses and cell numbers', 'sensitive' => true, 'module_name' => 'Identity and access'])
        ->and($body['ceilings']['guest'])->not->toContain('identity.person.view');
});

it('creates a custom role from a built-in one and applies changes straight away', function (): void {
    actAs($this->ws, $this->ws->owner);
    $role = createRole([
        'name' => 'Site manager', 'base' => 'staff', 'company_id' => $this->ekasi,
        'permissions' => ['organisation.company.view', 'organisation.branding.manage'],
    ])->assertCreated()->assertJsonPath('data.level', 'company')->json('data');

    $person = $this->ws->addCustomMember($role['id'], 'Ekasi iT Solutions');
    actAs($this->ws, $person);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->ekasi}/branding"), ['brand_color' => '#112233', 'wording' => []])->assertOk();

    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("roles/{$role['id']}"), ['name' => 'Site manager', 'permissions' => ['organisation.company.view']])
        ->assertOk()->assertJsonPath('data.member_count', 1);

    actAs($this->ws, $person);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$this->ekasi}/branding"), ['brand_color' => '#112233', 'wording' => []])->assertForbidden();
});

it('keeps custom roles inside their level', function (): void {
    actAs($this->ws, $this->ws->owner);

    createRole(['name' => 'Sneaky', 'base' => 'staff', 'permissions' => ['organisation.group.manage']])
        ->assertUnprocessable()->assertJsonPath('errors.permissions.0', fn (string $m) => str_contains($m, 'organisation.group.manage'));
    createRole(['name' => 'Nosy client', 'base' => 'guest_client', 'permissions' => ['identity.person.view']])->assertUnprocessable();
    createRole(['name' => 'Owner two', 'base' => 'group_owner', 'permissions' => []])->assertUnprocessable();
    createRole(['name' => 'Group one', 'base' => 'group_admin', 'company_id' => $this->ekasi, 'permissions' => []])->assertUnprocessable();
});

it('lets company admins create roles only for their company and within their access', function (): void {
    $admin = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    actAs($this->ws, $admin);

    createRole(['name' => 'Ekasi lead', 'base' => 'job_lead', 'company_id' => $this->ekasi, 'permissions' => ['identity.person.view']])->assertCreated();
    createRole(['name' => 'Everywhere', 'base' => 'staff', 'permissions' => []])->assertForbidden();
    createRole(['name' => 'Julocode lead', 'base' => 'staff', 'company_id' => $this->julocode, 'permissions' => []])->assertUnprocessable();
});

it('refuses to delete a role in use and rejects duplicate names', function (): void {
    actAs($this->ws, $this->ws->owner);
    $id = createRole(['name' => 'Dispatcher', 'base' => 'staff', 'permissions' => []])->assertCreated()->json('data.id');
    createRole(['name' => 'dispatcher', 'base' => 'staff', 'permissions' => []])->assertUnprocessable()->assertJsonPath('errors.name.0', 'There’s already a role with this name.');

    $this->ws->addCustomMember($id, 'Julocode');
    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url("roles/{$id}"))->assertStatus(409);

    $this->ws->within(fn () => Membership::query()->where('role_id', $id)->delete());
    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url("roles/{$id}"))->assertOk();
});

it('hides company roles from people in other companies and other groups', function (): void {
    actAs($this->ws, $this->ws->owner);
    $id = createRole(['name' => 'Ekasi only', 'base' => 'staff', 'company_id' => $this->ekasi, 'permissions' => []])->json('data.id');

    $julo = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Julocode');
    actAs($this->ws, $julo);
    expect(collect(roles()->json('data.custom'))->pluck('id'))->not->toContain($id);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("roles/{$id}"), ['name' => 'Mine', 'permissions' => []])->assertNotFound();

    $other = Workspace::create('Other Group');
    actAs($other, $other->owner);
    expect($other->within(fn () => Role::query()->count()))->toBe(0);
    $this->withHeader('Origin', 'http://'.$other->host())->deleteJson($other->url("roles/{$id}"))->assertNotFound();
});
