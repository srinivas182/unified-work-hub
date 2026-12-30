<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
});

function asMember(Workspace $ws, string $role, ?string $company = null): void
{
    $user = $ws->addMember($role, $company);
    signInWeb($ws, (string) $user->email)->assertOk();
}

it('adds a company with its own web address', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);

    $response = $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('companies'), ['name' => 'Julocode'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Julocode')
        ->assertJsonPath('data.addresses.0.host', 'julocode.uwh.test')
        ->assertJsonPath('data.addresses.0.status', 'active');

    // The new address works straight away and shows Julocode.
    $this->getJson('http://julocode.uwh.test/api/v1/workspace')
        ->assertOk()->assertJsonPath('data.company.id', $response->json('data.id'));

    // People who signed in before can see it now.
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))->assertJsonCount(3, 'data');
});

it('refuses a second company with the same name in a group, capitals and spaces ignored', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);
    $add = fn (string $name) => $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('companies'), ['name' => $name]);

    $add('  ekasi it   SOLUTIONS ')->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'There’s already a company called Ekasi iT Solutions in this group. Choose another name.');
    $julocode = $add('Julocode')->assertCreated()->json('data.id');

    // Renaming onto another company's name is refused; keeping its own name (or recasing it) is fine.
    $rename = fn (string $id, string $name) => $this->withHeader('Origin', $this->origin)->patchJson($this->ws->url("companies/{$id}"), ['name' => $name]);
    $rename($julocode, 'Ekasi iT Solutions')->assertUnprocessable()->assertJsonValidationErrors(['name']);
    $rename($julocode, 'JULOCODE')->assertOk();
    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))->assertJsonCount(3, 'data');
});

it('lists the terms a company may rename', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);

    $terms = $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))->assertOk()->json('wording_terms');

    expect($terms['job.singular'])->toBe('job')->and($terms)->toHaveKey('client.plural');
});

it('saves brand colour and renamed terms, ignoring blanks', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);
    $id = $this->ws->companyId('Ekasi iT Solutions');

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$id}/branding"), [
        'brand_color' => '#2563eb',
        'wording' => ['job.singular' => 'ticket', 'job.plural' => 'tickets', 'client.singular' => '  '],
    ])->assertOk()
        ->assertJsonPath('data.brand_color', '#2563EB')
        ->assertJsonPath('data.wording', ['job.singular' => 'ticket', 'job.plural' => 'tickets']);
});

it('rejects bad colours and unknown terms', function (array $body, string $field): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);
    $id = $this->ws->companyId('Ekasi iT Solutions');

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$id}/branding"), ['brand_color' => null, 'wording' => [], ...$body])
        ->assertUnprocessable()->assertJsonStructure(['errors' => [$field]]);
})->with([
    'not a colour' => [['brand_color' => 'blue'], 'brand_color'],
    'short hex' => [['brand_color' => '#fff'], 'brand_color'],
    'unknown term' => [['wording' => ['password' => 'x']], 'wording'],
]);

it('strips markup from renamed terms', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);
    $id = $this->ws->companyId('Ekasi iT Solutions');

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url("companies/{$id}/branding"), [
        'brand_color' => null, 'wording' => ['job.singular' => '<b>case</b><script>x</script>'],
    ])->assertOk()->assertJsonPath('data.wording', ['job.singular' => 'casex']);
});

it('archives a company, which stops its address, but never the last one', function (): void {
    signInWeb($this->ws, (string) $this->ws->owner->email);
    $ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $host = $this->ws->companyHost('Ekasi iT Solutions');

    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url("companies/{$ekasi}/archive"))->assertOk();
    $this->getJson("http://{$host}/api/v1/workspace")->assertNotFound();

    $hq = $this->ws->companyId('Gatsheni Holdings');
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url("companies/{$hq}/archive"))
        ->assertStatus(409)->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/last-company');
});

it('lets group admins rename the group', function (): void {
    asMember($this->ws, Membership::ROLE_GROUP_ADMIN);

    $this->withHeader('Origin', $this->origin)->patchJson($this->ws->url('group'), ['name' => 'Gatsheni Group'])->assertOk();
    $this->getJson($this->ws->url('workspace'))->assertJsonPath('data.name', 'Gatsheni Group');
});

it('lets company admins change only their own company', function (): void {
    asMember($this->ws, Membership::ROLE_COMPANY_ADMIN, 'Ekasi iT Solutions');
    $body = ['brand_color' => '#123456', 'wording' => []];

    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('companies/'.$this->ws->companyId('Ekasi iT Solutions').'/branding'), $body)->assertOk();
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('companies/'.$this->ws->companyId('Gatsheni Holdings').'/branding'), $body)->assertForbidden();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('companies'), ['name' => 'New Co'])->assertForbidden();
    $this->withHeader('Origin', $this->origin)->patchJson($this->ws->url('group'), ['name' => 'X'])->assertForbidden();
});

it('lets staff see their companies but change nothing', function (): void {
    asMember($this->ws, Membership::ROLE_STAFF, 'Ekasi iT Solutions');

    $this->withHeader('Origin', $this->origin)->getJson($this->ws->url('companies'))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ekasi iT Solutions');
    $this->withHeader('Origin', $this->origin)->putJson($this->ws->url('companies/'.$this->ws->companyId('Ekasi iT Solutions').'/branding'), ['brand_color' => null, 'wording' => []])
        ->assertForbidden();
});

it('shows the holding company on the group’s own address, not whichever company came first', function (): void {
    // Ekasi exists before the holding company is added, like a group that grew this way.
    // The fixture's own holding company gets another name first, so the group's name is free.
    signInWeb($this->ws, (string) $this->ws->owner->email);
    $this->withHeader('Origin', $this->origin)->patchJson($this->ws->url('companies/'.$this->ws->companyId('Gatsheni Holdings')), ['name' => 'Gatsheni Old Office'])->assertOk();
    $this->withHeader('Origin', $this->origin)->postJson($this->ws->url('companies'), ['name' => 'Gatsheni Holdings'])->assertCreated();

    $this->getJson($this->ws->url('workspace'))->assertOk()->assertJsonPath('data.company.name', 'Gatsheni Holdings');
});
