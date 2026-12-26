<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\PlatformSetting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 52 (ADR-0145): self sign-up, trials and billing switched on; launch support rota and close monitoring.
 */
beforeEach(function (): void {
    $this->launchOffset = -1;
    Cell::create(['key' => 'za-1', 'region' => 'jnb1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64), 'status' => 'active']);
    $this->pushed = [];
    Http::fake(['za-1.example/*' => function (Request $r) {
        $this->pushed[] = $r;

        return Http::response(['status' => 'ok']);
    }]);
    foreach (['starter' => 19900, 'growth' => 29900] as $key => $price) {
        Package::create(['key' => $key, 'version' => 1, 'name' => ucfirst($key), 'status' => 'published', 'modules' => [], 'features' => [], 'price_per_seat_minor' => $price,
            'currency' => 'ZAR', 'min_seats' => 1, 'guests_free' => true, 'limits' => [], 'trial_days' => 14]);
    }
});

function launchStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->launchOffset % 3])])->assertOk();

    return $staff;
}

function launchHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('opens the doors only when ready, or by an owner with a reason, and switches everything on in one step', function (): void {
    launchStaff('admin');
    $state = launchHq('GET', 'launch')->assertOk()->json('data');
    expect($state)->toMatchArray(['launched_at' => null, 'ready' => false, 'safeguards_required' => false])
        ->and(collect($state['preflight'])->pluck('key')->all())->toBe(['readiness', 'packages', 'trial', 'payments', 'sales', 'rota'])
        ->and(collect($state['preflight'])->firstWhere('key', 'packages')['done'])->toBeTrue()
        ->and($state['monitoring'])->toHaveKeys(['sign_ups_today', 'sign_ups_7d', 'trials_running', 'payments_failing', 'incidents_open', 'feedback_waiting', 'cells_not_reporting']);

    launchHq('POST', 'launch/open')->assertStatus(409)->assertJsonPath('open', fn (array $o): bool => in_array('All launch checks passed', $o, true));
    launchHq('POST', 'launch/open', ['override' => 'Because I want to launch now and ignore the checks'])->assertStatus(409); // only owners may override

    $owner = launchStaff('owner');
    launchHq('POST', 'launch/open', ['override' => 'too short'])->assertStatus(409);
    launchHq('POST', 'launch/open', ['override' => 'Pen test booked for next week; pilot customers agreed'])->assertStatus(409)->assertJsonPath('type', fn (string $t): bool => str_ends_with($t, 'no-trial'));

    launchHq('PUT', 'sign-ups', ['trial' => false, 'trial_package' => 'starter', 'after_trial_package' => 'growth'])->assertOk();
    $done = launchHq('POST', 'launch/open', ['override' => 'Pen test booked for next week; pilot customers agreed'])->assertOk()->json('data');
    expect($done)->toMatchArray(['sign_ups' => 'open', 'safeguards_required' => true, 'launched_by' => 'Owner Person'])
        ->and($done['launched_at'])->not->toBeNull()
        ->and($done['reach']['reached'])->toBe(1)
        ->and(PlatformSetting::query()->where('key', 'signup.trial')->value('value'))->toBe('on')
        ->and(app(CellFleet::class)->safeguardsRequired())->toBeTrue()
        ->and(HqAuditEvent::query()->where('action', 'hq.launch.opened')->exists())->toBeTrue();
    $settings = collect($this->pushed)->last()['settings'];
    expect($settings['launch.signups'])->toBe('open')->and($settings['signup.trial'])->toBe('on');
});

it('closes sign-ups to a waitlist in one step, and reopens them', function (): void {
    launchStaff('admin');
    launchHq('PUT', 'launch/sign-ups', ['mode' => 'shut'])->assertStatus(422);
    expect(launchHq('PUT', 'launch/sign-ups', ['mode' => 'waitlist'])->assertOk()->json('data.sign_ups'))->toBe('waitlist')
        ->and(collect($this->pushed)->last()['settings']['launch.signups'])->toBe('waitlist');
    expect(launchHq('PUT', 'launch/sign-ups', ['mode' => 'open'])->json('data.sign_ups'))->toBe('open');
    launchStaff('support');
    launchHq('PUT', 'launch/sign-ups', ['mode' => 'waitlist'])->assertForbidden();
});

it('keeps a support rota for who is on duty each day', function (): void {
    Carbon::setTestNow(Carbon::parse('2027-05-10 08:00', 'Africa/Johannesburg'));
    $thandi = launchStaff('support');
    $sizwe = HqStaff::create(['name' => 'Sizwe', 'email' => 'sizwe@uwh.example', 'password' => 'a-very-long-hq-password', 'role' => 'support']);
    launchHq('PUT', 'launch/rota/2027-05-10', ['primary_id' => $thandi->id, 'backup_id' => $thandi->id])->assertStatus(422);
    launchHq('PUT', 'launch/rota/2027-05-10', ['primary_id' => (string) Str::uuid7()])->assertStatus(422);
    $rota = launchHq('PUT', 'launch/rota/2027-05-10', ['primary_id' => $thandi->id, 'backup_id' => $sizwe->id, 'note' => 'Launch day'])->assertOk()->json('data');
    expect($rota)->toHaveCount(14)
        ->and($rota[0])->toMatchArray(['date' => '2027-05-10', 'weekday' => 'Mon', 'primary' => ['id' => $thandi->id, 'name' => 'Support Person'], 'note' => 'Launch day'])
        ->and(launchHq('GET', 'launch')->json('data.on_duty'))->toBe(['primary' => 'Support Person', 'backup' => 'Sizwe']);
    launchStaff('finance');
    launchHq('PUT', 'launch/rota/2027-05-11', ['primary_id' => $sizwe->id])->assertForbidden();
    Carbon::setTestNow();
});
