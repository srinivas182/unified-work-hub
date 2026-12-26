<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Partner;
use App\Modules\Hq\Models\PartnerReferral;
use App\Modules\Hq\Models\Subscription;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 53A (ADR-0146): the numbers at the top of HQ's list pages. Counts only.
 */
beforeEach(fn () => $this->insightsOffset = -1);

function insightsStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->insightsOffset % 3])])->assertOk();

    return $staff;
}

function insightsHq(string $path): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->getJson('http://hq.uwh.test/api/v1/hq/'.$path);
}

it('counts ideas and issues by where they stand, without titles or customer names', function (): void {
    $group = (string) Str::uuid7();
    foreach ([['idea', 'new'], ['idea', 'planned'], ['issue', 'new'], ['issue', 'done']] as [$kind, $status]) {
        HqFeedback::create(['id' => (string) Str::uuid7(), 'group_id' => $group, 'cell' => 'za-1', 'kind' => $kind, 'title' => 'Secret title', 'votes' => 1, 'status' => $status]);
    }
    insightsStaff('support');
    $res = insightsHq('insights/feedback')->assertOk();
    $kpis = collect($res->json('data.kpis'))->pluck('value', 'key');
    expect($kpis->all())->toMatchArray(['new' => 2, 'ideas' => 2, 'issues' => 1, 'done_month' => 1])
        ->and($res->json('data.series.points'))->toHaveCount(8)
        ->and($res->getContent())->not->toContain('Secret title')->not->toContain($group);
});

it('shows partner referrals as a funnel, and package revenue in cents', function (): void {
    $partner = Partner::create(['name' => 'Soweto Tech', 'code' => 'SOW', 'email' => 'p@example.com', 'commission_percent' => 20, 'commission_months' => 12, 'status' => 'active']);
    PartnerReferral::create(['partner_id' => $partner->id, 'customer_name' => 'Spaza Co', 'signed_up_at' => now(), 'first_paid_at' => now()]);
    PartnerReferral::create(['partner_id' => $partner->id, 'customer_name' => 'Taxi Rank Ltd']);
    $pkg = Package::create(['key' => 'starter', 'version' => 1, 'name' => 'Starter', 'status' => 'published', 'modules' => [], 'features' => [], 'price_per_seat_minor' => 19900,
        'currency' => 'ZAR', 'min_seats' => 1, 'guests_free' => true, 'limits' => [], 'trial_days' => 14]);
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    foreach ([['active', 5], ['trial', 3]] as $i => [$status, $seats]) {
        $group = (string) Str::uuid7();
        DirectoryGroup::create(['group_id' => $group, 'cell_id' => $cell->id, 'slug' => "shop-{$i}", 'status' => 'active', 'name' => "Shop {$i}", 'companies' => 1]);
        Subscription::create(['group_id' => $group, 'package_id' => $pkg->id, 'seats' => $seats, 'status' => $status]);
    }

    insightsStaff('finance');
    $partners = insightsHq('insights/partners')->assertOk();
    expect(collect($partners->json('data.kpis'))->pluck('value', 'key')->all())->toMatchArray(['active' => 1, 'referrals' => 2, 'signed' => 1, 'paying' => 1])
        ->and($partners->getContent())->not->toContain('Spaza Co');
    $customers = insightsHq('insights/customers')->assertOk();
    expect(collect($customers->json('data.kpis'))->pluck('value', 'key')->all())->toMatchArray(['total' => 2, 'new_month' => 2])
        ->and($customers->json('data.series.points'))->toHaveCount(8)
        ->and($customers->getContent())->not->toContain('Shop 0');
    $packages = collect(insightsHq('insights/packages')->assertOk()->json('data.kpis'))->pluck('value', 'key');
    expect($packages->all())->toMatchArray(['published' => 1, 'revenue' => 99500, 'seats' => 5, 'trials' => 1]);
});

it('answers for cells, status, quarantines, compromises, reports and sign-ups, each for the right people', function (): void {
    insightsStaff('admin');
    foreach (['cells', 'status', 'quarantines', 'security-compromises', 'security-reports', 'sign-ups'] as $page) {
        expect(insightsHq("insights/{$page}")->assertOk()->json('data.kpis'))->toHaveCount(4);
    }
    insightsStaff('support');
    insightsHq('insights/security-reports')->assertForbidden();
    insightsHq('insights/sign-ups')->assertForbidden();
    insightsHq('insights/status')->assertOk();
});

it('needs an HQ sign-in, and refuses unknown pages', function (): void {
    insightsHq('insights/feedback')->assertUnauthorized();
    insightsStaff('admin');
    insightsHq('insights/nothing')->assertNotFound();
});
