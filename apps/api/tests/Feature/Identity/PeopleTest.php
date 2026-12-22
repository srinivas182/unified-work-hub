<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

beforeEach(function (): void {
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
});

function people(array $query = []): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->getJson(test()->ws->url('people').($query === [] ? '' : '?'.http_build_query($query)));
}

function membershipOf(Workspace $ws, string $userId, ?string $companyId): Membership
{
    return $ws->within(fn () => Membership::query()->where('user_id', $userId)->where('company_id', $companyId)->firstOrFail());
}

it('hides contact details from people who may not see them', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    $colleague = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');

    actAs($this->ws, $staff);
    $row = collect(people()->assertOk()->json('data'))->firstWhere('user_id', $colleague->id);
    expect($row['name'])->toBe($colleague->name)->and($row['email'])->toBeNull()->and($row['hidden_fields'])->toBe(['email', 'phone']);

    actAs($this->ws, $this->ws->owner);
    $row = collect(people()->json('data'))->firstWhere('user_id', $colleague->id);
    expect($row['email'])->toBe($colleague->email)->and($row['hidden_fields'])->toBe([]);
});

it('shows only people in companies the viewer can see', function (): void {
    $ekasiStaff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    $juloStaff = $this->ws->addMember(Membership::ROLE_STAFF, 'Julocode');

    actAs($this->ws, $ekasiStaff);
    $ids = collect(people()->json('data'))->pluck('user_id');
    expect($ids)->toContain($ekasiStaff->id, $this->ws->owner->id)->not->toContain($juloStaff->id);
    people(['company_id' => $this->ws->companyId('Julocode')])->assertForbidden();

    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url('people/'.membershipOf($this->ws, $juloStaff->id, $this->ws->companyId('Julocode'))->id))->assertNotFound();
});

it('changes roles, but never your own and never the last owner', function (): void {
    $admin = $this->ws->addMember(Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    actAs($this->ws, $admin);

    $id = membershipOf($this->ws, $staff->id, $this->ekasi)->id;
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("people/{$id}"), ['role' => 'supervisor'])
        ->assertOk()->assertJsonPath('data.role_name', 'Supervisor');
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('people/'.membershipOf($this->ws, $admin->id, $this->ekasi)->id), ['role' => 'staff'])
        ->assertStatus(409);
    $ownerMembership = membershipOf($this->ws, $this->ws->owner->id, null)->id;
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("people/{$ownerMembership}"), ['role' => 'group_admin'])->assertForbidden();

    $second = $this->ws->addMember('group_admin');
    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url("people/{$ownerMembership}"))->assertStatus(409);
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('people/'.membershipOf($this->ws, $second->id, null)->id), ['role' => 'staff'])
        ->assertUnprocessable();
});

it('removes people, who then lose access', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    actAs($this->ws, $this->ws->owner);
    $this->withHeader('Origin', $this->origin)->deleteJson($this->ws->url('people/'.membershipOf($this->ws, $staff->id, $this->ekasi)->id))->assertOk();

    actAs($this->ws, $this->ws->owner); // fresh session
    $this->flushSession();
    signInWeb($this->ws, (string) $staff->email)->assertUnprocessable();
});

it('shows an admin what someone else can do, and records it', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    $row = membershipOf($this->ws, $staff->id, $this->ekasi);

    actAs($this->ws, $this->ws->owner);
    $view = $this->getJson($this->ws->url("people/{$row->id}/view-as"))->assertOk();
    expect($view->json('data.permissions.owner'))->toBeFalse()
        ->and($view->json('data.name'))->toBe($staff->name)
        ->and($view->json("data.permissions.companies.{$this->ekasi}"))->toContain('work.job.view')
        ->and($view->json('data.permissions.companies.'.$this->ws->companyId('Julocode')))->toBe([]);

    expect(collect($this->getJson($this->ws->url('audit-events'))->assertOk()->json('data'))->pluck('action'))->toContain('identity.person.viewed_as');
});

it('only lets people who manage roles see the app as someone else', function (): void {
    $staff = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    $colleague = $this->ws->addMember(Membership::ROLE_STAFF, 'Ekasi iT Solutions');
    $row = membershipOf($this->ws, $colleague->id, $this->ekasi);

    actAs($this->ws, $staff);
    $this->getJson($this->ws->url("people/{$row->id}/view-as"))->assertForbidden();
});

it('can’t see the app as someone in another workspace', function (): void {
    $other = Workspace::create();
    $stranger = $other->addMember(Membership::ROLE_STAFF);
    $row = $other->within(fn () => Membership::query()->where('user_id', $stranger->id)->firstOrFail());

    actAs($this->ws, $this->ws->owner);
    $this->getJson($this->ws->url("people/{$row->id}/view-as"))->assertNotFound();
});
