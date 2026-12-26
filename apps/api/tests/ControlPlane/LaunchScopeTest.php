<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 50 (ADR-0143): confirm launch scope (M8). Sprint 51: founding businesses confirm each industry fits.
 */
beforeEach(fn () => $this->scopeOffset = -1);

function scopeStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->scopeOffset % 3])])->assertOk();

    return $staff;
}

function scopeHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('marks each module and industry in, later or out, then confirms the launch scope', function (): void {
    scopeStaff('admin');
    $board = scopeHq('GET', 'launch-scope')->assertOk()->json('data');
    $items = collect($board['items']);
    expect($items->where('kind', 'pack')->count())->toBe(count((array) config('uwh.industry_packs')))
        ->and($items->firstWhere('key', 'module:work'))->toMatchArray(['core' => true, 'decision' => 'in'])
        ->and($items->firstWhere('key', 'module:assets')['decision'])->toBeNull()
        ->and($board['confirmed'])->toBeNull();

    scopeHq('PUT', 'launch-scope/items/module:work', ['decision' => 'later'])->assertStatus(422);
    scopeHq('PUT', 'launch-scope/items/module:nothing', ['decision' => 'in'])->assertNotFound();
    scopeHq('POST', 'launch-scope/confirm')->assertStatus(409);

    scopeHq('PUT', 'launch-scope/items/pack:agriculture', ['decision' => 'later', 'note' => 'No founding farm yet'])->assertOk();
    // "Everything still open is in", in one go.
    $open = $items->whereNull('decision')->where('key', '!=', 'pack:agriculture')->map(fn (array $i): array => ['key' => $i['key'], 'decision' => 'in'])->values()->all();
    scopeHq('PUT', 'launch-scope/items', ['items' => $open])->assertOk();
    $done = scopeHq('POST', 'launch-scope/confirm')->assertOk()->json('data');
    expect($done['counts'])->toMatchArray(['undecided' => 0, 'later' => 1])
        ->and($done['confirmed'])->toMatchArray(['by' => 'Admin Person', 'later' => 1])
        ->and(collect($done['items'])->firstWhere('key', 'pack:agriculture'))->toMatchArray(['decision' => 'later', 'note' => 'No founding farm yet', 'decided_by' => 'Admin Person'])
        ->and(HqAuditEvent::query()->where('action', 'hq.launch_scope.confirmed')->exists())->toBeTrue();
});

it('records which founding business confirmed each industry fits', function (): void {
    scopeStaff('support');
    scopeHq('PUT', 'launch-scope/items/pack:solar', ['decision' => 'in'])->assertForbidden(); // deciding scope is admins and finance
    scopeHq('PUT', 'launch-scope/items/pack:it-services/fit', ['business' => 'Ekasi iT Solutions', 'note' => 'Tickets, contracts and call-outs fit as they are.'])->assertOk();
    scopeHq('PUT', 'launch-scope/items/module:assets/fit', ['business' => 'Ekasi iT Solutions'])->assertNotFound();
    $board = scopeHq('GET', 'launch-scope')->json('data');
    expect(collect($board['items'])->firstWhere('key', 'pack:it-services')['fit'])->toMatchArray(['business' => 'Ekasi iT Solutions', 'note' => 'Tickets, contracts and call-outs fit as they are.'])
        ->and($board['counts']['fit_confirmed'])->toBe(1);

    scopeHq('PUT', 'launch-scope/items/pack:it-services/fit', ['business' => null])->assertOk();
    expect(scopeHq('GET', 'launch-scope')->json('data.counts.fit_confirmed'))->toBe(0);
});
