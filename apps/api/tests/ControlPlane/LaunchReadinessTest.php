<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\Safeguards;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\LaunchScopeItem;
use App\Modules\Hq\Models\PlatformSetting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 51 (ADR-0144): "All launch checks passed", in one list.
 */
beforeEach(function (): void {
    $this->readyOffset = -1;
    $this->cell = Cell::create(['key' => 'za-1', 'region' => 'jnb1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64), 'status' => 'active']);
});

function readyStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->readyOffset % 3])])->assertOk();

    return $staff;
}

function readyHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('works out what it can, and takes the rest with evidence', function (): void {
    readyStaff('admin');
    $board = readyHq('GET', 'launch-readiness')->assertOk()->json('data');
    $by = collect($board['checks'])->keyBy('key');
    expect($board)->toMatchArray(['total' => 10, 'ready' => false])
        ->and($by['pen_test_internal']['done'])->toBeTrue()
        ->and($by['help_centre']['done'])->toBeTrue()
        ->and($by->only(['pen_test_outside', 'load_test', 'dr_drill', 'popia_lawyer', 'safeguards', 'scope', 'industries', 'support'])->every(fn (array $c): bool => ! $c['done']))->toBeTrue();

    readyHq('PUT', 'launch-readiness/pen_test_outside', ['done' => true])->assertStatus(422);
    readyHq('PUT', 'launch-readiness/safeguards', ['done' => true, 'note' => 'Trying to tick it'])->assertNotFound();
    foreach (['pen_test_outside' => 'Report from Orange Cyberdefense, all highs fixed', 'load_test' => '200 at once: p95 310 ms, p99 890 ms, 0.1% errors', 'dr_drill' => 'Drill on 2 May, restore in 41 minutes', 'popia_lawyer' => 'Reviewed by our privacy lawyer'] as $key => $note) {
        readyHq('PUT', "launch-readiness/{$key}", ['done' => true, 'note' => $note, 'link' => 'https://drive.example/evidence'])->assertOk();
    }
    foreach (app(Safeguards::class)->checklist($this->cell->id)['items'] as $i) {
        app(Safeguards::class)->confirm($this->cell->id, $i['key'], 'Evidence filed', 'Muzi');
    }
    PlatformSetting::query()->create(['key' => 'our_whatsapp.support', 'value' => '+27600000000']);
    PlatformSetting::query()->create(['key' => 'launch.scope_confirmed', 'value' => json_encode(['at' => now()->toIso8601String(), 'by' => 'Muzi', 'in' => 1, 'later' => 0, 'out' => 0])]);
    foreach (array_keys((array) config('uwh.industry_packs')) as $pack) {
        LaunchScopeItem::query()->create(['key' => "pack:{$pack}", 'decision' => $pack === 'it-services' ? 'in' : 'later']);
    }
    expect(collect(readyHq('GET', 'launch-readiness')->json('data.checks'))->firstWhere('key', 'industries')['done'])->toBeFalse();
    LaunchScopeItem::query()->whereKey('pack:it-services')->update(['fit_confirmed_by' => 'Ekasi iT Solutions', 'fit_confirmed_on' => now()->toDateString()]);

    $board = readyHq('GET', 'launch-readiness')->json('data');
    expect($board)->toMatchArray(['done' => 10, 'ready' => true])
        ->and(collect($board['checks'])->firstWhere('key', 'load_test'))->toMatchArray(['note' => '200 at once: p95 310 ms, p99 890 ms, 0.1% errors', 'done_by' => 'Admin Person'])
        ->and(HqAuditEvent::query()->where('action', 'hq.launch_check.done')->count())->toBe(4);
});

it('starts the load test on staging from HQ, with no command run by hand', function (): void {
    readyStaff('admin');
    expect(readyHq('POST', 'launch-readiness/load-test')->assertOk()->json('data'))->toMatchArray(['started' => false]);

    foreach (['provisioning.github_repo' => 'gatsheni/unified-work-hub', 'provisioning.github_token' => 'github_pat_test'] as $k => $v) {
        PlatformSetting::query()->create(['key' => $k, 'value' => $v]);
    }
    $sent = [];
    Http::fake(['api.github.com/*' => function (Request $r) use (&$sent) {
        $sent[] = $r;

        return Http::response(null, 204);
    }]);
    readyHq('POST', 'launch-readiness/load-test', ['vus' => 200, 'duration' => 'ten minutes'])->assertStatus(422);
    $started = readyHq('POST', 'launch-readiness/load-test', ['people' => 200, 'vus' => 200, 'duration' => '10m'])->assertOk()->json('data');
    expect($started['started'])->toBeTrue()
        ->and($sent[0]->url())->toBe('https://api.github.com/repos/gatsheni/unified-work-hub/actions/workflows/load-test.yml/dispatches')
        ->and($sent[0]['inputs'])->toBe(['people' => '200', 'vus' => '200', 'duration' => '10m'])
        ->and(collect(readyHq('GET', 'launch-readiness')->json('data.checks'))->firstWhere('key', 'load_test')['started_at'])->not->toBeNull();

    readyStaff('support');
    readyHq('POST', 'launch-readiness/load-test')->assertForbidden();
    readyHq('PUT', 'launch-readiness/dr_drill', ['done' => true, 'note' => 'Not mine to say'])->assertForbidden();
});
