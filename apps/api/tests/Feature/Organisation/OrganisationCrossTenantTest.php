<?php

declare(strict_types=1);

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Workspace;

/* Companies, branding and web addresses never cross between customers. */

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('brand');
    $this->a = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->b = Workspace::create('Other Customer', ['Other Co']);
    $this->other = $this->b->companyId('Other Co');
    signInWeb($this->a, (string) $this->a->owner->email)->assertOk();
    $this->origin = 'http://'.$this->a->host();
});

it('does not list or change another customer’s companies', function (): void {
    $names = collect($this->withHeader('Origin', $this->origin)->getJson($this->a->url('companies'))->json('data'))->pluck('name')->all();
    expect($names)->not->toContain('Other Co');

    foreach ([
        ['patch', "companies/{$this->other}", ['name' => 'Taken']],
        ['put', "companies/{$this->other}/branding", ['brand_color' => '#000000', 'wording' => []]],
        ['post', "companies/{$this->other}/archive", []],
        ['post', "companies/{$this->other}/domains", ['host' => 'evil.example.com']],
        ['delete', "companies/{$this->other}/logo", []],
    ] as [$method, $path, $body]) {
        $status = $this->withHeader('Origin', $this->origin)->json($method, $this->a->url($path), $body)->status();
        expect($status)->toBeIn([403, 404]);
    }

    $this->withHeader('Origin', $this->origin)
        ->post($this->a->url("companies/{$this->other}/logo"), ['logo' => UploadedFile::fake()->image('x.png')], ['Accept' => 'application/json'])
        ->assertStatus(403);
    $this->b->within(fn () => expect(Company::query()->whereKey($this->other)->value('name'))->toBe('Other Co'));
});

it('does not check or remove another customer’s web addresses', function (): void {
    $otherDomain = collect($this->b->within(fn () => Domain::query()->where('group_id', $this->b->group->id)->pluck('id')))->first();

    $this->withHeader('Origin', $this->origin)->postJson($this->a->url("domains/{$otherDomain}/check"))->assertNotFound();
    $this->withHeader('Origin', $this->origin)->deleteJson($this->a->url("domains/{$otherDomain}"))->assertNotFound();
});

it('does not switch into another customer’s company', function (): void {
    $this->withHeader('Origin', $this->origin)->postJson($this->a->url('auth/switch-company'), ['company_id' => $this->other])->assertForbidden();
});
