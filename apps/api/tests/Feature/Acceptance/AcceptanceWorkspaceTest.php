<?php

declare(strict_types=1);

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

/*
 * Sprint 18 done when: all three companies set up on staging from the pack
 * with sample data. The command goes through the real API as each person.
 */
it('sets Gatsheni, Ekasi and Julocode up from the packs, with their group rules and sample data', function (): void {
    Notification::fake();
    expect(Artisan::call('uwh:acceptance-workspace', ['--owner-email' => 'muzi@gatsheni.example.invalid']))->toBe(0);
    preg_match('/\(group ([0-9a-f-]{36})\)/', Artisan::output(), $m);

    $muzi = User::query()->where('email', 'muzi@gatsheni.example.invalid')->firstOrFail();
    $muzi->forceFill(['password' => UserFactory::PASSWORD])->save();
    $this->ws = Workspace::adopt($m[1], $muzi);
    $this->origin = 'http://'.$this->ws->host();
    actAs($this->ws, $muzi);

    $companies = collect(api('GET', 'companies')->json('data'))->keyBy('name');
    expect($companies->keys()->all())->toContain('Ekasi iT Solutions', 'Julocode')
        ->and($companies['Ekasi iT Solutions']['wording']['job.singular'])->toBe('ticket');
    expect(collect(api('GET', "companies/{$companies['Ekasi iT Solutions']['id']}/job-types")->json('data'))->pluck('name'))->toContain('Support ticket', 'Project');
    expect(collect(api('GET', 'approval-rules')->json('data'))->pluck('name')->all())->toContain('Big quotes need Muzi', 'Purchases from R20 000');
    $rules = api('GET', 'routing/rules')->json('data');
    expect($rules)->toHaveCount(2)->and(collect($rules)->every(fn (array $r): bool => $r['active'] && $r['proposed_by'] === null))->toBeTrue();
    expect(api('GET', 'clients')->json('data'))->toHaveCount(4)
        ->and(api('GET', 'jobs')->json('data'))->toHaveCount(5)
        ->and(collect(api('GET', 'workflows')->json('data'))->where('status', 'draft'))->not->toBeEmpty();
});

it('refuses to run on production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    $this->artisan('uwh:acceptance-workspace')->assertFailed();
});
