<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\Hq\Models\HqAbuseReport;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Security\AbuseReportLink;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/* Sprint 54B (ADR-0152): "Report it" from an email lands with HQ, who decide. */
beforeEach(function (): void {
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->group = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $cell->id, 'slug' => 'shady', 'status' => 'trial', 'name' => 'Shady Traders', 'companies' => 1]);
});

function abuseReport(array $body): TestResponse
{
    return test()->postJson('http://app.uwh.test/api/v1/security/abuse-reports', $body);
}

function abuseHq(string $role, string $method, string $path, array $body = []): TestResponse
{
    $staff = HqStaff::query()->where('role', $role)->first() ?? HqStaff::create(['name' => ucfirst($role), 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    if ($staff->two_factor_secret === null) {
        $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    }
    static $signedIn = null;
    static $uses = [];
    if ($signedIn !== $staff->id) {
        $offset = [0, 1, -1][($uses[$staff->id] = ($uses[$staff->id] ?? -1) + 1) % 3];
        test()->flushSession();
        app('auth')->forgetGuards();
        test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
            ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, $offset)])->assertOk();
        $signedIn = $staff->id;
    }

    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('takes a report with a genuine link, gives the same answer for a fake one, and shows HQ who sent it', function (): void {
    abuseReport(['ref' => AbuseReportLink::sign($this->group, now()->getTimestamp()), 'kind' => 'phishing', 'details' => '<b>Asked for my banking PIN</b>', 'email' => 'Lindiwe@Example.com'])
        ->assertStatus(202)->assertJsonPath('status', 'thanks');
    abuseReport(['ref' => 'v1.forged.forged', 'kind' => 'spam'])->assertStatus(202)->assertJsonPath('status', 'thanks');
    abuseReport(['kind' => 'nonsense'])->assertUnprocessable();

    expect(HqAbuseReport::query()->whereNotNull('group_id')->count())->toBe(1)
        ->and(HqAbuseReport::query()->whereNull('group_id')->count())->toBe(1);

    $list = abuseHq('support', 'GET', 'abuse-reports')->assertOk()->json('data');
    $real = collect($list)->firstWhere('group_id', $this->group);
    expect($real)->toMatchArray(['workspace' => 'Shady Traders', 'reports_30_days' => 1, 'kind' => 'phishing', 'details' => 'Asked for my banking PIN', 'reporter_email' => 'lindiwe@example.com']);

    abuseHq('finance', 'PATCH', "abuse-reports/{$real['id']}", ['status' => 'handled'])->assertForbidden(); // finance can look, not act
    abuseHq('support', 'PATCH', "abuse-reports/{$real['id']}", ['status' => 'handled'])->assertOk();
    expect(abuseHq('support', 'GET', 'abuse-reports')->json('data'))->toHaveCount(1);
});

it('never quarantines on its own, however many reports arrive', function (): void {
    for ($i = 0; $i < 8; $i++) {
        abuseReport(['ref' => AbuseReportLink::sign($this->group, now()->getTimestamp()), 'kind' => 'spam'])->assertStatus(202);
        app('cache')->flush(); // past the per-address limit, as from many addresses
    }
    expect(DirectoryGroup::query()->find($this->group)?->status)->toBe('trial');
});
