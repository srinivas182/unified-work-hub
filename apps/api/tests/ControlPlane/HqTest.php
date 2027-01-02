<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Events\CustomerAdded;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\PlatformSetting;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Notifications\DemoRequested;
use App\Modules\Hq\Notifications\SecurityReportMail;
use App\Modules\Hq\Services\PlatformKeys;
use App\Modules\Hq\Services\PlatformSettings;
use App\Modules\Payroll\Services\Tax\TaxYear;
use App\Support\Platform\PlatformConfig;
use App\Support\Security\RequestSignature;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

const HQ_PASSWORD = 'a-very-long-hq-password';

beforeEach(function (): void {
    $this->origin = 'http://hq.uwh.test';
    $this->cellSecret = Str::random(64);
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => $this->cellSecret]);
    $this->group = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $this->group, 'cell_id' => $cell->id, 'slug' => 'gatsheni', 'status' => 'trial', 'name' => 'Gatsheni Holdings', 'companies' => 3]);
    DirectoryHost::create(['host' => 'gatsheni.uwh.test', 'group_id' => $this->group, 'is_primary' => true]);
    DirectoryGroup::query()->whereKey($this->group)->update(['paid_seats' => 12, 'guests' => 4]);

    $this->cellCalls = [];
    $this->cellDown = false;
    Http::fake(['za-1.example/*' => function (Request $request) {
        if ($this->cellDown) {
            return Http::response(null, 500);
        }
        $this->cellCalls[] = $request;

        return Http::response(['data' => ['passkeys' => true], 'status' => 'ok']);
    }]);
});

function hqStaff(string $role = 'owner', bool $twoFactor = true): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => HQ_PASSWORD, 'role' => $role]);
    if ($twoFactor) {
        $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    }

    return $staff;
}

function hqSignIn(HqStaff $staff, ?int $offset = 0): TestResponse
{
    test()->flushSession();
    app('auth')->forgetGuards();
    $code = $staff->two_factor_secret !== null && $offset !== null ? totp($staff->two_factor_secret, $offset) : null;

    return test()->withHeader('Origin', test()->origin)->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => HQ_PASSWORD, 'code' => $code]);
}

function hq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', test()->origin)->json($method, 'http://hq.uwh.test/api/v1/hq/'.ltrim($path, '/'), $body);
}

function packageBody(array $extra = []): array
{
    return [...['key' => 'work-hub', 'name' => 'Work Hub', 'description' => 'Jobs, inbox and approvals', 'modules' => [], 'features' => ['passkeys'],
        'price_per_seat_minor' => 19900, 'currency' => 'ZAR', 'min_seats' => 1], ...$extra];
}

it('requires email, password and an authenticator code, and each code works once', function (): void {
    $staff = hqStaff();

    hqSignIn($staff, null)->assertUnprocessable()->assertJsonPath('detail', 'Check your email, password and authenticator code.');
    hqSignIn($staff)->assertOk()->assertJsonPath('data.role', 'owner')->assertJsonPath('two_factor_setup_required', false);
    hqSignIn($staff->refresh())->assertUnprocessable(); // same code again

    $this->withHeader('Origin', $this->origin)->postJson('http://hq.uwh.test/api/v1/hq/sign-in', ['email' => 'nobody@uwh.example', 'password' => HQ_PASSWORD])
        ->assertUnprocessable()->assertJsonPath('detail', 'Check your email, password and authenticator code.');
});

it('makes new staff set up two-step sign-in before anything else', function (): void {
    $staff = hqStaff('support', twoFactor: false);
    hqSignIn($staff)->assertOk()->assertJsonPath('two_factor_setup_required', true);

    hq('GET', 'customers')->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/two-factor-setup-required');
    $setup = hq('POST', 'two-factor')->assertOk()->json('data');
    expect($setup['qr_svg'])->toContain('<svg');
    $secret = $setup['secret'];
    hq('POST', 'two-factor/confirm', ['code' => totp($secret)])->assertOk();
    hq('GET', 'customers')->assertOk();
});

it('keeps HQ closed to customers and to disabled staff', function (): void {
    hq('GET', 'customers')->assertUnauthorized();
    $staff = hqStaff();
    hqSignIn($staff)->assertOk();
    $staff->forceFill(['disabled_at' => now()])->save();
    app('auth')->forgetGuards(); // each real request loads the staff member afresh
    hq('GET', 'customers')->assertUnauthorized();
});

it('lists customers with seats used and guests, without business data', function (): void {
    hqSignIn(hqStaff())->assertOk();

    $customer = hq('GET', 'customers?q=gats')->assertOk()->json('data.0');
    expect($customer)->toMatchArray(['name' => 'Gatsheni Holdings', 'host' => 'gatsheni.uwh.test', 'paid_seats_used' => 12, 'guests' => 4, 'companies' => 3, 'cell' => 'za-1'])
        ->and($customer['subscription'])->toBeNull();
    expect(hq('GET', 'customers?q=nothing-like-this')->json('data'))->toBe([]);
});

it('drafts, publishes and versions packages without ever changing a published one', function (): void {
    hqSignIn(hqStaff('finance'))->assertOk();

    $draft = hq('POST', 'packages', packageBody())->assertCreated()->json('data');
    expect($draft['modules'])->toContain('identity', 'organisation', 'audit')->and($draft['guests_free'])->toBeTrue();
    hq('POST', 'packages', packageBody(['features' => ['made-up']]))->assertUnprocessable();
    hq('PUT', "packages/{$draft['id']}", [...packageBody(['price_per_seat_minor' => 17900]), 'key' => null])->assertUnprocessable();
    hq('PUT', "packages/{$draft['id']}", array_diff_key(packageBody(['price_per_seat_minor' => 17900]), ['key' => 1]))->assertOk();
    hq('POST', "packages/{$draft['id']}/publish")->assertOk()->assertJsonPath('data.status', 'published');

    hq('PUT', "packages/{$draft['id']}", array_diff_key(packageBody(), ['key' => 1]))->assertStatus(409);
    $v2 = hq('POST', "packages/{$draft['id']}/new-version")->assertCreated()->json('data');
    expect($v2['version'])->toBe(2)->and($v2['status'])->toBe('draft');
    hq('POST', "packages/{$v2['id']}/publish")->assertOk();

    $statuses = collect(hq('GET', 'packages')->json('data'))->pluck('status', 'version')->all();
    expect($statuses)->toBe([2 => 'published', 1 => 'superseded']);
});

it('lets finance draft, sell, reprice and stop selling add-ons; support can only look (57H)', function (): void {
    hqSignIn(hqStaff('finance'))->assertOk();
    $body = ['key' => 'payroll', 'name' => 'Payroll', 'description' => 'Payslips', 'pricing' => 'per_person', 'price_minor' => 3900, 'module' => 'payroll'];
    hq('POST', 'addons', [...$body, 'module' => 'made-up'])->assertUnprocessable();
    hq('POST', 'addons', [...$body, 'pricing' => 'weekly'])->assertUnprocessable();
    $a = hq('POST', 'addons', $body)->assertCreated()->json('data');
    expect($a['status'])->toBe('draft');
    hq('POST', 'addons', $body)->assertStatus(409);
    hq('POST', "addons/{$a['id']}/status", ['status' => 'published'])->assertOk()->assertJsonPath('data.status', 'published');
    hq('PUT', "addons/{$a['id']}", [...array_diff_key($body, ['key' => 1]), 'price_minor' => 4500])->assertOk()->assertJsonPath('data.price_minor', 4500);
    hq('POST', "addons/{$a['id']}/status", ['status' => 'retired'])->assertOk();
    hq('PUT', "addons/{$a['id']}", array_diff_key($body, ['key' => 1]))->assertStatus(409);
    expect(hq('GET', 'addons')->json('data.0.customers'))->toBe(0);

    hqSignIn(hqStaff('support'))->assertOk();
    hq('GET', 'addons')->assertOk();
    hq('POST', 'addons', [...$body, 'key' => 'other'])->assertForbidden();
});

it('sets a subscription, works out the monthly amount and pushes package features to the cell', function (): void {
    hqSignIn(hqStaff())->assertOk();
    $id = hq('POST', 'packages', packageBody(['min_seats' => 5]))->json('data.id');
    hq('PUT', "customers/{$this->group}/subscription", ['package_id' => $id, 'seats' => 10, 'status' => 'active'])
        ->assertUnprocessable()->assertJsonPath('errors.package_id.0', 'Choose a package that is on sale.');
    hq('POST', "packages/{$id}/publish")->assertOk();
    hq('PUT', "customers/{$this->group}/subscription", ['package_id' => $id, 'seats' => 3, 'status' => 'active'])->assertUnprocessable();

    $customer = hq('PUT', "customers/{$this->group}/subscription", ['package_id' => $id, 'seats' => 10, 'status' => 'active'])->assertOk()->json('data');
    expect($customer['subscription'])->toMatchArray(['seats' => 10, 'monthly_minor' => 199000, 'currency' => 'ZAR', 'over_by' => 2])
        ->and(collect($customer['features'])->firstWhere('key', 'passkeys'))->toMatchArray(['enabled' => true, 'source' => 'package']);

    $call = collect($this->cellCalls)->first(fn ($c) => str_ends_with($c->url(), '/features'));
    expect($call->url())->toBe("https://za-1.example/internal/v1/groups/{$this->group}/features")
        ->and($call['features'])->toBe(['passkeys' => true, 'social-sign-in' => null, 'whatsapp-credits' => null])
        ->and($call->header(RequestSignature::HEADER_KEY_ID)[0])->toBe('control-plane');
    $path = (string) parse_url($call->url(), PHP_URL_PATH);
    expect(hash_equals(RequestSignature::compute('PUT', $path, $call->body(), (int) $call->header(RequestSignature::HEADER_TIMESTAMP)[0],
        $call->header(RequestSignature::HEADER_NONCE)[0], $this->cellSecret), $call->header(RequestSignature::HEADER_SIGNATURE)[0]))->toBeTrue();
});

it('sends the package’s modules, limits and what is on sale to the cell, so a change applies without a deploy', function (): void {
    hqSignIn(hqStaff())->assertOk();
    $starter = hq('POST', 'packages', packageBody(['key' => 'starter', 'name' => 'Starter', 'modules' => ['desk'], 'limits' => ['companies' => 1, 'people' => 5], 'trial_days' => 14]))
        ->assertCreated()->json('data');
    expect($starter)->toMatchArray(['limits' => ['companies' => 1, 'people' => 5], 'trial_days' => 14]);
    hq('POST', "packages/{$starter['id']}/publish")->assertOk();
    $growth = hq('POST', 'packages', packageBody(['key' => 'growth', 'name' => 'Growth', 'modules' => ['desk', 'site', 'property'], 'price_per_seat_minor' => 29900]))->json('data');
    hq('POST', "packages/{$growth['id']}/publish")->assertOk();

    hq('PUT', "customers/{$this->group}/subscription", ['package_id' => $starter['id'], 'seats' => 5, 'status' => 'active'])->assertOk();
    $call = collect($this->cellCalls)->first(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($call)->not->toBeNull()
        ->and($call['package'])->toBe(['key' => 'starter', 'name' => 'Starter'])
        ->and($call['modules'])->toContain('desk')
        // R2: 50 AI credits a person a month by default, × 5 people.
        ->and($call['limits'])->toBe(['companies' => 1, 'people' => 5, 'ai_credits' => 250])
        ->and(array_column($call['offers'], 'name'))->toBe(['Starter', 'Growth'])
        ->and($call['offers'][1]['modules'])->toContain('site');
});

it('overrides a feature for one customer and can go back to the package', function (): void {
    hqSignIn(hqStaff('support'))->assertOk();

    $features = hq('PUT', "customers/{$this->group}/features/passkeys", ['enabled' => true])->assertOk()->json('data.features');
    expect(collect($features)->firstWhere('key', 'passkeys'))->toMatchArray(['enabled' => true, 'source' => 'override']);
    $features = hq('PUT', "customers/{$this->group}/features/passkeys", ['enabled' => null])->assertOk()->json('data.features');
    expect(collect($features)->firstWhere('key', 'passkeys'))->toMatchArray(['enabled' => false, 'source' => 'default'])
        ->and(collect($this->cellCalls)->last()['features'])->toBe(['passkeys' => null, 'social-sign-in' => null, 'whatsapp-credits' => null]);
    hq('PUT', "customers/{$this->group}/features/unknown", ['enabled' => true])->assertUnprocessable();
});

it('pauses and restores a workspace in its cell, with a reason', function (): void {
    hqSignIn(hqStaff('support'))->assertOk();

    hq('POST', "customers/{$this->group}/pause")->assertUnprocessable();
    hq('POST', "customers/{$this->group}/pause", ['reason' => 'Unpaid for 60 days'])->assertOk()->assertJsonPath('data.status', 'suspended');
    expect(collect($this->cellCalls)->last()['status'])->toBe('suspended');
    hq('POST', "customers/{$this->group}/resume")->assertOk()->assertJsonPath('data.status', 'active');
});

it('changes nothing when the cell can’t be reached', function (): void {
    $this->cellDown = true;
    hqSignIn(hqStaff())->assertOk();

    hq('POST', "customers/{$this->group}/pause", ['reason' => 'Test'])->assertStatus(503);
    expect(DirectoryGroup::query()->find($this->group)?->status)->toBe('trial');
});

it('limits each HQ role to its own work', function (): void {
    hqSignIn(hqStaff('support'))->assertOk();
    hq('POST', 'packages', packageBody())->assertForbidden();
    hq('PUT', 'templates', ['key' => 'it-services', 'name' => 'IT services', 'kind' => 'industry-pack', 'status' => 'draft', 'requires_modules' => []])->assertForbidden();

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('POST', "customers/{$this->group}/pause", ['reason' => 'x x x'])->assertForbidden();
    hq('PUT', "customers/{$this->group}/features/passkeys", ['enabled' => true])->assertForbidden();
});

it('registers templates and lists every module from its manifest', function (): void {
    hqSignIn(hqStaff('admin'))->assertOk();

    $modules = hq('GET', 'modules')->assertOk()->json();
    expect(collect($modules['data'])->pluck('key'))->toContain('identity', 'hq', 'control-plane')
        ->and($modules['features'][0]['key'])->toBe('passkeys');

    hq('PUT', 'templates', ['key' => 'it-services', 'name' => 'IT services', 'kind' => 'industry-pack', 'industry' => 'IT', 'status' => 'draft', 'requires_modules' => ['identity']])->assertOk();
    hq('PUT', 'templates', ['key' => 'it-services', 'name' => 'IT services', 'kind' => 'industry-pack', 'status' => 'draft', 'requires_modules' => ['no-such-module']])->assertUnprocessable();
    expect(hq('GET', 'templates')->json('data'))->toHaveCount(1);
});

it('records every HQ action in an append-only log', function (): void {
    hqSignIn(hqStaff())->assertOk();
    hq('POST', "customers/{$this->group}/pause", ['reason' => 'Unpaid'])->assertOk();

    $actions = collect(hq('GET', 'audit-events')->assertOk()->json('data'))->pluck('action');
    expect($actions)->toContain('hq.sign_in.succeeded', 'hq.customer.paused');

    expect(fn () => DB::transaction(fn () => DB::update('update hq_audit_events set action = ?', ['tampered'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::delete('delete from hq_audit_events')))->toThrow(QueryException::class);
    expect(HqAuditEvent::query()->where('action', 'hq.customer.paused')->count())->toBe(1);
});

it('records usage reported by the hosting cell only', function (): void {
    $other = Cell::create(['key' => 'za-2', 'region' => 'fra1', 'origin_url' => 'https://za-2.example', 'signing_key' => 'other-secret']);
    expect($other->key)->toBe('za-2');

    signedPut("/internal/v1/directory/groups/{$this->group}/usage", ['paid_seats' => 20, 'guests' => 7], 'za-1', $this->cellSecret)->assertOk();
    signedPut("/internal/v1/directory/groups/{$this->group}/usage", ['paid_seats' => 1, 'guests' => 0], 'za-2', 'other-secret')->assertStatus(409);
    expect(DirectoryGroup::query()->find($this->group))->paid_seats->toBe(20)->guests->toBe(7);
});

it('edits industry packs in the template studio and publishes them to cells', function (): void {
    hqSignIn(hqStaff('admin'))->assertOk();
    $pack = ['words' => ['solar', 'panels', 'inverter'], 'wording' => null, 'job_types' => [
        ['name' => 'Installation', 'statuses' => 'quoted', 'fields' => [['key' => 'roof', 'label' => 'Roof type', 'type' => 'select', 'options' => ['Tile', 'Tin'], 'required' => false]]],
    ], 'workflows' => ['urgent-job', 'big-quote'], 'roles' => [['role' => 'staff', 'why' => 'Installers']], 'dashboard' => 'company', 'routing_words' => ['solar', 'inverter']];
    $body = ['key' => 'solar', 'name' => 'Solar installers', 'kind' => 'industry-pack', 'industry' => 'Energy', 'description' => 'Solar installs.', 'requires_modules' => []];

    hq('PUT', 'templates', $body + ['status' => 'draft', 'content' => ['job_types' => [['name' => 'X', 'fields' => [['key' => 'Bad Key', 'label' => 'x', 'type' => 'text']]]]]])
        ->assertUnprocessable()->assertJsonPath('errors.content.0', 'Job type 1, field 1: needs a different short name (lowercase letters, numbers and _).');
    hq('PUT', 'templates', $body + ['status' => 'draft', 'content' => $pack])->assertOk()->assertJsonPath('data.version', 1);

    $feed = fn () => test()->call('GET', 'http://control.uwh.test/internal/v1/templates/industry-packs', [], [], [],
        collect(RequestSignature::headers('za-1', $this->cellSecret, 'GET', '/internal/v1/templates/industry-packs', ''))->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['HTTP_ACCEPT' => 'application/json']);
    expect($feed()->assertOk()->json('data'))->toBe([]);

    hq('PUT', 'templates', $body + ['status' => 'published', 'content' => $pack])->assertOk()->assertJsonPath('data.version', 1);
    $pack['routing_words'][] = 'battery';
    hq('PUT', 'templates', $body + ['status' => 'published', 'content' => $pack])->assertOk()->assertJsonPath('data.version', 2);

    $published = $feed()->assertOk()->json('data.0');
    expect($published)->toMatchArray(['key' => 'solar', 'version' => 2])
        ->and($published['content']['name'])->toBe('Solar installers')
        ->and($published['content']['routing_words'])->toBe(['solar', 'inverter', 'battery']);
    test()->call('GET', 'http://control.uwh.test/internal/v1/templates/industry-packs', [], [], [], ['HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();
});

it('receives ideas and issues from the hosting cell only, and sends HQ’s answer back', function (): void {
    $item = (string) Str::uuid7();
    $send = fn (string $key, string $secret, array $extra = []) => test()->call('PUT', "http://control.uwh.test/internal/v1/feedback/{$item}", [], [], [],
        collect(RequestSignature::headers($key, $secret, 'PUT', "/internal/v1/feedback/{$item}", $json = json_encode(array_merge(['group_id' => $this->group, 'kind' => 'idea', 'title' => 'Voice notes on jobs', 'details' => null, 'page' => '/jobs', 'votes' => 3, 'status' => 'new'], $extra), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)))
            ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json);

    $send('za-1', $this->cellSecret)->assertOk();
    Cell::create(['key' => 'za-2', 'region' => 'fra1', 'origin_url' => 'https://za-2.example', 'signing_key' => 'other-secret']);
    $send('za-2', 'other-secret')->assertStatus(409);
    $send('za-1', $this->cellSecret, ['votes' => 5])->assertOk();

    hqSignIn(hqStaff('support'))->assertOk();
    $list = hq('GET', 'feedback')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0])->toMatchArray(['title' => 'Voice notes on jobs', 'votes' => 5, 'workspace' => 'Gatsheni Holdings', 'status' => 'new']);
    hq('PUT', "feedback/{$item}", ['status' => 'planned', 'reply' => 'Next quarter.'])->assertOk();
    $call = collect($this->cellCalls)->last();
    expect($call->url())->toBe("https://za-1.example/internal/v1/groups/{$this->group}/feedback/{$item}")
        ->and($call['status'])->toBe('planned');

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('PUT', "feedback/{$item}", ['status' => 'done'])->assertForbidden();
});

it('shows the business at a glance: customers, revenue, seats and cell health', function (): void {
    hqSignIn(hqStaff())->assertOk();
    $id = hq('POST', 'packages', packageBody(['min_seats' => 5]))->json('data.id');
    hq('POST', "packages/{$id}/publish")->assertOk();
    hq('PUT', "customers/{$this->group}/subscription", ['package_id' => $id, 'seats' => 10, 'status' => 'active'])->assertOk();

    $data = hq('GET', 'overview')->assertOk()->json('data');
    expect($data['customers'])->toMatchArray(['total' => 1])
        ->and($data['monthly_revenue'])->toBe([['currency' => 'ZAR', 'minor' => 199000]])
        ->and($data['seats'])->toBe(['sold' => 10, 'used' => 12, 'guests' => 4])
        ->and($data['attention']['over_seats'])->toBe(1)
        ->and($data['new_per_week'])->toHaveCount(12)
        ->and(array_sum(array_column($data['new_per_week'], 'count')))->toBe(1)
        // This customer's cell hasn't reported usage yet, so it shows as needing a look.
        ->and($data['cells'][0])->toMatchArray(['key' => 'za-1', 'customers' => 1, 'not_reporting' => 1]);

    DirectoryGroup::query()->whereKey($this->group)->update(['usage_reported_at' => now()]);
    expect(hq('GET', 'overview')->json('data.cells.0.not_reporting'))->toBe(0);
});

it('keeps the overview to HQ staff who may see customers', function (): void {
    $this->getJson('http://hq.uwh.test/api/v1/hq/overview')->assertUnauthorized();
});

it('lets HQ set platform keys in the console, never shows secrets again, and sends them to every cell', function (): void {
    hqSignIn(hqStaff())->assertOk();

    $microsoft = collect(hq('GET', 'platform')->assertOk()->json('data'))->firstWhere('key', 'microsoft');
    expect($microsoft['ready'])->toBeFalse()
        ->and($microsoft['redirects'])->not->toBeEmpty()
        ->and(collect($microsoft['fields'])->firstWhere('key', 'tenant')['default'])->toBe('common');

    // The payment webhooks HQ shows are on HQ's own public address (hq.<domain>), the one the edge serves (R1).
    $shown = collect(hq('GET', 'platform')->json('data'))->pluck('redirects')->flatten()->filter(fn ($r) => str_contains((string) $r, '/hq/webhooks/'))->values();
    expect($shown)->toHaveCount(2)->and($shown->every(fn ($r) => str_starts_with((string) $r, 'https://hq.')))->toBeTrue();

    hq('PUT', 'platform/microsoft', ['values' => ['client_id' => 'not-a-guid']])->assertUnprocessable()->assertJsonValidationErrors(['values.client_id']);
    $saved = hq('PUT', 'platform/microsoft', ['values' => ['client_id' => '11111111-2222-3333-4444-555555555555', 'client_secret' => 'very-secret-value', 'tenant' => '']])
        ->assertOk()->assertJsonPath('cells.reached', 1);
    $fields = collect(collect($saved->json('data'))->firstWhere('key', 'microsoft')['fields'])->keyBy('key');
    expect($fields['client_id']['value'])->toBe('11111111-2222-3333-4444-555555555555')
        ->and($fields['client_secret']['source'])->toBe('hq')
        ->and($fields['client_secret']['value'])->toBeNull()
        ->and(json_encode($saved->json()))->not->toContain('very-secret-value');

    // The push to the cell carries the keys; the cell can also fetch them, signed.
    $push = collect($this->cellCalls)->first(fn ($r) => str_ends_with($r->url(), '/internal/v1/platform/settings'));
    expect($push['settings'])->toMatchArray(['microsoft.client_id' => '11111111-2222-3333-4444-555555555555', 'microsoft.client_secret' => 'very-secret-value']);
    $feed = test()->call('GET', 'http://control.uwh.test/internal/v1/platform/settings', [], [], [],
        collect(RequestSignature::headers('za-1', $this->cellSecret, 'GET', '/internal/v1/platform/settings', ''))->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['HTTP_ACCEPT' => 'application/json']);
    expect($feed->assertOk()->json('data')['microsoft.client_secret'])->toBe('very-secret-value');
    test()->call('GET', 'http://control.uwh.test/internal/v1/platform/settings', [], [], [], ['HTTP_ACCEPT' => 'application/json'])->assertUnauthorized();

    // An empty secret keeps the saved one; the database never holds it in plain text.
    hq('PUT', 'platform/microsoft', ['values' => ['client_id' => '11111111-2222-3333-4444-555555555555', 'client_secret' => '']])->assertOk();
    expect(DB::table('hq_platform_settings')->where('key', 'microsoft.client_secret')->value('value'))->not->toContain('very-secret-value')
        ->and(HqAuditEvent::query()->where('action', 'hq.platform.saved')->count())->toBe(2);
    hq('POST', 'platform/microsoft/test')->assertOk()->assertJsonPath('data.ok', true);
});

it('sets email sending in HQ, sends a test email, and shows what needs attention (Sprint 56A)', function (): void {
    Mail::fake();
    hqSignIn($staff = hqStaff())->assertOk();
    $groups = collect(hq('GET', 'platform')->assertOk()->json('data'))->keyBy('key');
    expect($groups['email']['category'])->toBe('messaging')
        ->and($groups['email']['status'])->toBe('not_set')
        ->and($groups['ai']['category'])->toBe('ai')
        ->and($groups['paystack']['category'])->toBe('payments');

    hq('POST', 'platform/email/test')->assertOk()->assertJsonPath('data.ok', false);
    hq('PUT', 'platform/email', ['values' => ['host' => 'smtp relay', 'from_address' => 'nope']])->assertUnprocessable()
        ->assertJsonValidationErrors(['values.host', 'values.from_address']);
    hq('PUT', 'platform/email', ['values' => ['host' => 'smtp-relay.brevo.com', 'port' => '587', 'username' => 'hello@uwh.example', 'password' => 'smtp-key-1',
        'from_address' => 'hello@uwh.example', 'from_name' => '']])->assertOk();

    // The control plane sends through it straight away; cells get it with the other keys.
    expect(config('mail.default'))->toBe('smtp')->and(config('mail.mailers.smtp.host'))->toBe('smtp-relay.brevo.com')
        ->and(config('mail.from.address'))->toBe('hello@uwh.example');
    $push = collect($this->cellCalls)->last(fn ($r) => str_ends_with($r->url(), '/internal/v1/platform/settings'));
    expect($push['settings'])->toMatchArray(['email.host' => 'smtp-relay.brevo.com', 'email.password' => 'smtp-key-1']);

    hq('POST', 'platform/email/test')->assertOk()->assertJsonPath('data.ok', true)
        ->assertJsonPath('data.message', "Sent a test email to {$staff->email}. Check the inbox (and spam).");
    expect(collect(hq('GET', 'platform')->json('data'))->firstWhere('key', 'email')['status'])->toBe('connected');
});

it('sends through Brevo’s API when HQ has its key, with plain words when Brevo says no (ADR-0161)', function (): void {
    $sent = [];
    $replies = [new MockResponse('{"messageId":"<1@brevo>"}', ['http_code' => 201]), new MockResponse('{"code":"unauthorized","message":"Key not found"}', ['http_code' => 401])];
    app()->bind('uwh.mail.http', function () use (&$sent, &$replies) {
        return new MockHttpClient(function (string $method, string $url, array $options) use (&$sent, &$replies) {
            $sent[] = ['method' => $method, 'url' => $url, 'headers' => $options['normalized_headers'] ?? [], 'body' => json_decode((string) $options['body'], true)];

            return array_shift($replies);
        });
    });
    $staff = hqStaff();
    $staff->forceFill(['email' => 'srini@mayuraconsultancy.com'])->save(); // a real-looking address: made-up ones are never sent to
    hqSignIn($staff)->assertOk();
    hq('PUT', 'platform/email', ['values' => ['api_key' => 'smtp-key-not-api']])->assertUnprocessable()->assertJsonValidationErrors(['values.api_key']);
    hq('PUT', 'platform/email', ['values' => ['api_key' => 'xkeysib-'.str_repeat('a1', 20), 'from_address' => 'hello@uwh.example', 'from_name' => 'Unified Work Hub']])->assertOk();

    // No SMTP details needed: the key alone sets email up, here and on the cells.
    expect(config('mail.default'))->toBe('brevo')->and(config('mail.mailers.brevo.key'))->toBe('xkeysib-'.str_repeat('a1', 20));
    $push = collect($this->cellCalls)->last(fn ($r) => str_ends_with($r->url(), '/internal/v1/platform/settings'));
    expect($push['settings'])->toHaveKey('email.api_key');
    expect(collect(hq('GET', 'platform')->json('data'))->firstWhere('key', 'email')['status'])->not->toBe('not_set');

    hq('POST', 'platform/email/test')->assertOk()->assertJsonPath('data.ok', true)
        ->assertJsonPath('data.message', "Sent a test email through Brevo to {$staff->email}. Check the inbox (and spam).");
    expect($sent[0]['url'])->toBe('https://api.brevo.com/v3/smtp/email')
        ->and($sent[0]['headers']['api-key'][0] ?? '')->toBe('api-key: xkeysib-'.str_repeat('a1', 20))
        ->and($sent[0]['body']['sender'])->toMatchArray(['email' => 'hello@uwh.example'])
        ->and($sent[0]['body']['to'][0]['email'])->toBe($staff->email);

    hq('POST', 'platform/email/test')->assertOk()->assertJsonPath('data.ok', false)
        ->assertJsonPath('data.message', 'Brevo didn’t accept this API key. Create a new one under SMTP & API → API keys.');
});

it('checks platform keys with the provider and keeps them to HQ admins', function (): void {
    Http::fake([
        'api.anthropic.com/*' => Http::sequence()->push(['data' => []])->push(['error' => 'bad key'], 401),
        'graph.facebook.com/*' => Http::response(['id' => '123456', 'name' => 'UWH WhatsApp']),
    ]);
    hqSignIn(hqStaff())->assertOk();
    hq('PUT', 'platform/ai', ['values' => ['anthropic_key' => 'sk-ant-test-key', 'model' => '']])->assertOk();
    hq('POST', 'platform/ai/test')->assertOk()->assertJsonPath('data.ok', true);
    hq('POST', 'platform/ai/test')->assertOk()->assertJsonPath('data.ok', false)->assertJsonPath('data.message', 'That AI key wasn’t accepted.');
    hq('PUT', 'platform/meta', ['values' => ['app_id' => '123456', 'app_secret' => str_repeat('a', 32), 'verify_token' => 'tok-123']])->assertOk();
    hq('POST', 'platform/meta/test')->assertOk()->assertJsonPath('data.message', 'Meta accepted the app “UWH WhatsApp”.');
    hq('POST', 'platform/google/test')->assertOk()->assertJsonPath('data.ok', false);

    hqSignIn(hqStaff('support'))->assertOk();
    hq('GET', 'platform')->assertForbidden();
    hq('PUT', 'platform/ai', ['values' => ['anthropic_key' => 'sk-ant-x']])->assertForbidden();
});

/** Two published packages: a Growth trial and a Starter to land on afterwards (Sprint 29B). */
function trialPackages(): array
{
    $growth = hq('POST', 'packages', packageBody(['key' => 'growth', 'name' => 'Growth', 'modules' => ['desk', 'property'], 'trial_days' => 14, 'price_per_seat_minor' => 29900]))->json('data');
    hq('POST', "packages/{$growth['id']}/publish")->assertOk();
    $starter = hq('POST', 'packages', packageBody(['key' => 'starter', 'name' => 'Starter', 'modules' => ['desk'], 'trial_days' => 14]))->json('data');
    hq('POST', "packages/{$starter['id']}/publish")->assertOk();

    return [$growth, $starter];
}

it('switches sign-up trials on only with a trial and an after-trial package, and tells every cell (Sprint 29B)', function (): void {
    hqSignIn(hqStaff('admin'))->assertOk();
    trialPackages();

    hq('PUT', 'sign-ups', ['trial' => true, 'trial_package' => null, 'after_trial_package' => null])->assertUnprocessable()
        ->assertJsonValidationErrors(['trial_package', 'after_trial_package']);
    hq('PUT', 'sign-ups', ['trial' => true, 'trial_package' => 'growth', 'after_trial_package' => 'growth'])->assertJsonValidationErrors(['after_trial_package']);
    hq('PUT', 'sign-ups', ['trial' => true, 'trial_package' => 'nope', 'after_trial_package' => 'starter'])->assertJsonValidationErrors(['trial_package']);

    $this->cellCalls = [];
    hq('PUT', 'sign-ups', ['trial' => true, 'trial_package' => 'growth', 'after_trial_package' => 'starter'])->assertOk()
        ->assertJsonPath('data.trial', true)->assertJsonPath('data.trial_package', 'growth')->assertJsonPath('cells.reached', 1);
    $push = collect($this->cellCalls)->first(fn ($c) => str_ends_with($c->url(), '/platform/settings'));
    expect($push['settings'])->toMatchArray(['signup.trial' => 'on', 'signup.trial_days' => '14'])
        ->and(HqAuditEvent::query()->where('action', 'hq.sign_ups.saved')->exists())->toBeTrue();

    // Support staff can't change it.
    hqSignIn(hqStaff('support'))->assertOk();
    hq('PUT', 'sign-ups', ['trial' => false, 'trial_package' => null, 'after_trial_package' => null])->assertForbidden();
});

it('starts a new workspace’s free trial with no card, then moves it to the after-trial package when it ends (Sprint 29B)', function (): void {
    hqSignIn(hqStaff('admin'))->assertOk();
    trialPackages();
    $this->travelTo(Carbon::parse('2027-01-04 08:00', 'Africa/Johannesburg'));

    // Off: nothing happens.
    event(new CustomerAdded($this->group));
    expect(Subscription::query()->count())->toBe(0);

    hq('PUT', 'sign-ups', ['trial' => true, 'trial_package' => 'growth', 'after_trial_package' => 'starter'])->assertOk();
    $this->cellCalls = [];
    event(new CustomerAdded($this->group));
    $sub = Subscription::query()->where('group_id', $this->group)->firstOrFail();
    expect($sub->status)->toBe('trial')->and($sub->trial_ends_on?->toDateString())->toBe('2027-01-18');
    $push = collect($this->cellCalls)->first(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($push['status'])->toBe('trial')->and($push['trial_ends_on'])->toBe('2027-01-18')->and($push['modules'])->toContain('property');

    // A second report changes nothing.
    event(new CustomerAdded($this->group));
    expect(Subscription::query()->count())->toBe(1);

    // The last day is still the trial; the day after, it moves (data kept, Growth-only modules locked).
    $this->travelTo(Carbon::parse('2027-01-18 09:00', 'Africa/Johannesburg'));
    $this->artisan('hq:end-sign-up-trials')->assertSuccessful();
    expect($sub->refresh()->status)->toBe('trial');
    $this->travelTo(Carbon::parse('2027-01-19 00:20', 'Africa/Johannesburg'));
    $this->cellCalls = [];
    $this->artisan('hq:end-sign-up-trials')->expectsOutput('Moved 1 ended trials.')->assertSuccessful();
    expect($sub->refresh()->status)->toBe('active')->and($sub->package?->key)->toBe('starter');
    $push = collect($this->cellCalls)->first(fn ($c) => str_ends_with($c->url(), '/entitlements'));
    expect($push['status'])->toBe('active')->and($push['modules'])->not->toContain('property');
});

it('keeps our WhatsApp numbers in HQ and sends them to every cell (Sprint 30B)', function (): void {
    hqSignIn(hqStaff('admin'))->assertOk();
    hq('PUT', 'platform/our_whatsapp', ['values' => ['sales' => '0825550199']])->assertUnprocessable();
    $this->cellCalls = [];
    hq('PUT', 'platform/our_whatsapp', ['values' => ['sales' => '+27825550199', 'support' => '+27825550100']])->assertOk();
    $push = collect($this->cellCalls)->first(fn ($c) => str_ends_with($c->url(), '/platform/settings'));
    expect($push['settings'])->toMatchArray(['our_whatsapp.sales' => '+27825550199', 'our_whatsapp.support' => '+27825550100'])
        ->and($push['settings'])->toHaveKey('website.packages');
});

it('merges the same idea from two workspaces so one answer reaches both, and publishes what’s new to every cell', function (): void {
    $other = (string) Str::uuid7();
    DirectoryGroup::create(['group_id' => $other, 'cell_id' => Cell::query()->where('key', 'za-1')->value('id'), 'slug' => 'julocode', 'status' => 'trial', 'name' => 'Julocode', 'companies' => 1]);
    $first = (string) Str::uuid7();
    $second = (string) Str::uuid7();
    HqFeedback::create(['id' => $first, 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'idea', 'title' => 'Voice notes on jobs', 'votes' => 4, 'status' => 'new']);
    HqFeedback::create(['id' => $second, 'group_id' => $other, 'cell' => 'za-1', 'kind' => 'idea', 'title' => 'Add voice note to a job', 'votes' => 2, 'status' => 'new']);

    hqSignIn(hqStaff())->assertOk();
    $list = collect(hq('GET', 'feedback')->assertOk()->json('data'))->keyBy('id');
    expect($list[$first]['alike'])->toBe([$second]);

    hq('PUT', "feedback/{$second}/merge", ['into' => $first])->assertOk();
    hq('PUT', "feedback/{$first}/merge", ['into' => $first])->assertStatus(422);
    $list = collect(hq('GET', 'feedback')->json('data'))->keyBy('id');
    expect($list[$first])->toMatchArray(['merged' => 1, 'total_votes' => 6, 'alike' => []]);

    $this->cellCalls = [];
    hq('PUT', "feedback/{$first}", ['status' => 'done', 'reply' => 'Live today.'])->assertOk();
    $urls = collect($this->cellCalls)->map(fn (Request $r): string => $r->url())->all();
    expect($urls)->toContain("https://za-1.example/internal/v1/groups/{$this->group}/feedback/{$first}")
        ->toContain("https://za-1.example/internal/v1/groups/{$other}/feedback/{$second}")
        ->and(HqFeedback::query()->find($second)?->status)->toBe('done');

    $this->cellCalls = [];
    hq('POST', 'changelog', ['title' => 'Voice notes on jobs', 'body' => 'Hold the mic on any job.', 'published_on' => '2026-12-24'])->assertCreated();
    $push = collect($this->cellCalls)->first(fn (Request $r): bool => str_ends_with($r->url(), '/platform/settings'));
    $entries = json_decode((string) $push['settings']['changelog'], true);
    expect($entries[0])->toMatchArray(['title' => 'Voice notes on jobs', 'body' => 'Hold the mic on any job.', 'published_on' => '2026-12-24']);

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('POST', 'changelog', ['title' => 'Nope', 'body' => 'x', 'published_on' => '2026-12-24'])->assertForbidden();
    hq('PUT', "feedback/{$second}/merge", ['into' => null])->assertForbidden();
});

it('rewards an accepted idea once, tells the workspace, and lets billing staff add thank-you credit (Sprint 30D)', function (): void {
    $item = (string) Str::uuid7();
    HqFeedback::create(['id' => $item, 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'idea', 'title' => 'Voice notes on jobs', 'votes' => 4, 'status' => 'new']);
    hqSignIn(hqStaff())->assertOk();

    hq('PUT', "feedback/{$item}", ['status' => 'planned', 'reply' => 'Next month.'])->assertOk();
    $push = collect($this->cellCalls)->last(fn (Request $r): bool => str_contains($r->url(), "/feedback/{$item}"));
    expect($push['reward'])->toBe(10000);
    hq('PUT', "feedback/{$item}", ['status' => 'done'])->assertOk();
    $push = collect($this->cellCalls)->last(fn (Request $r): bool => str_contains($r->url(), "/feedback/{$item}"));
    expect($push['reward'])->toBeNull()
        ->and(collect(hq('GET', 'feedback')->assertOk()->json('data'))->pluck('reward', 'id')->all())->toBe([$item => 10000]);

    hq('POST', "customers/{$this->group}/rewards", ['amount' => 25000, 'note' => 'Reported a security issue'])->assertCreated()
        ->assertJsonPath('data.balance', 35000)->assertJsonPath('data.lines.0.kind', 'goodwill');
    hq('GET', "customers/{$this->group}/rewards")->assertOk()->assertJsonPath('data.lines.1.note', 'Idea: Voice notes on jobs');
    hq('POST', "customers/{$this->group}/rewards", ['amount' => 50, 'note' => 'Too small'])->assertStatus(422);
    hq('GET', 'customers/'.Str::uuid7().'/rewards')->assertNotFound();

    hqSignIn(hqStaff('support'))->assertOk();
    hq('GET', "customers/{$this->group}/rewards")->assertOk();
    hq('POST', "customers/{$this->group}/rewards", ['amount' => 25000, 'note' => 'Nope'])->assertForbidden();
});

it('collects the website bot’s unanswered questions, turns them into answers for every cell, and lists demo bookings (Sprint 30E)', function (): void {
    Notification::fake();
    PlatformSetting::query()->create(['key' => 'our_whatsapp.demo_email', 'value' => 'sales@uwh.example']);
    $fromCell = function (string $path, array $body) {
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return test()->call('PUT', "http://control.uwh.test/internal/v1/{$path}", [], [], [],
            collect(RequestSignature::headers('za-1', $this->cellSecret, 'PUT', "/internal/v1/{$path}", $json))
                ->mapWithKeys(fn ($v, $k) => ['HTTP_'.strtoupper(str_replace('-', '_', $k)) => $v])->all() + ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json);
    };
    $fromCell('website/questions', ['question' => 'Do you integrate with Sage Pastel?'])->assertOk();
    $fromCell('website/questions', ['question' => 'do you integrate with sage pastel'])->assertOk();
    $demo = (string) Str::uuid7();
    $fromCell("website/demo-requests/{$demo}", ['name' => 'Thabo', 'email' => 'thabo@example.co.za', 'phone' => null, 'company' => 'Ekasi iT', 'day' => '2027-03-09', 'part' => 'morning', 'note' => null])->assertCreated();
    $fromCell("website/demo-requests/{$demo}", ['name' => 'Thabo', 'email' => 'thabo@example.co.za', 'day' => '2027-03-09', 'part' => 'morning'])->assertOk(); // a retry
    Notification::assertSentOnDemand(DemoRequested::class, fn (DemoRequested $n, array $c, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'sales@uwh.example' && $n->company === 'Ekasi iT');

    hqSignIn(hqStaff())->assertOk();
    $state = hq('GET', 'website/bot')->assertOk()->json('data');
    expect($state['answers'])->toHaveCount(8)
        ->and($state['questions'])->toHaveCount(1)->and($state['questions'][0])->toMatchArray(['question' => 'Do you integrate with Sage Pastel?', 'times' => 2]);

    $this->cellCalls = [];
    hq('POST', 'website/answers', ['question' => 'Do you work with Sage Pastel?', 'answer' => 'Not yet: invoices export to CSV for Pastel today.', 'from_question' => $state['questions'][0]['id']])->assertCreated()
        ->assertJsonCount(0, 'data.questions')->assertJsonCount(9, 'data.answers');
    $push = collect($this->cellCalls)->first(fn (Request $r): bool => str_ends_with($r->url(), '/platform/settings'));
    expect(collect(json_decode((string) $push['settings']['website.answers'], true))->pluck('question'))->toContain('Do you work with Sage Pastel?');

    expect(hq('GET', 'website/demos')->assertOk()->json('data.0'))->toMatchArray(['name' => 'Thabo', 'company' => 'Ekasi iT', 'day' => '2027-03-09', 'status' => 'new']);
    hq('PUT', "website/demos/{$demo}", ['status' => 'booked'])->assertOk()->assertJsonPath('data.status', 'booked');

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('POST', 'website/answers', ['question' => 'Nope nope', 'answer' => 'Nope nope'])->assertForbidden();

    // POPIA: bookings go 90 days after the day.
    Carbon::setTestNow(Carbon::parse('2027-06-10 03:00', 'Africa/Johannesburg'));
    $this->artisan('hq:purge-website')->expectsOutput('Deleted 1 demo bookings, 0 old questions and 0 old abuse reports.');
    Carbon::setTestNow();
});

it('checks every cell each minute, shows incidents in plain words, and publishes the status page to separate storage (Sprint 31B)', function (): void {
    Storage::fake('status');
    config(['uwh.status.disk' => 'status']);
    $this->cellDown = true;
    foreach ([1, 2] as $_) {
        $this->artisan('hq:check-cells')->expectsOutput('0 cells answered.');
    }
    hqSignIn(hqStaff('support'))->assertOk();
    expect(hq('GET', 'status')->assertOk()->json('data'))->toMatchArray(['state' => 'slow']); // two misses: a blip, not down yet
    $this->artisan('hq:check-cells');
    expect(hq('GET', 'status')->json('data.state'))->toBe('down');
    $this->cellDown = false;
    Http::fake(['za-1.example/api/v1/health' => Http::response(['status' => 'ok'])]);
    $this->artisan('hq:check-cells')->expectsOutput('1 cells answered.');
    expect(hq('GET', 'status')->json('data.state'))->toBe('ok');

    $id = hq('POST', 'status/incidents', ['title' => 'Inbox & WhatsApp <script>x</script>', 'impact' => 'minor', 'cells' => ['za-1'], 'message' => 'Meta is delaying messages; we’re watching it.'])
        ->assertCreated()->assertJsonPath('data.state', 'slow')->json('data.incidents.0.id');
    $page = Storage::disk('status')->get('index.html');
    expect($page)->toContain('Some problems')->toContain('Inbox &amp; WhatsApp x')->not->toContain('<script>')
        ->and(json_decode((string) Storage::disk('status')->get('status.json'), true)['incidents'][0]['status'])->toBe('investigating');
    hq('PUT', "status/incidents/{$id}", ['status' => 'resolved', 'message' => 'Messages are flowing again.'])->assertOk()->assertJsonPath('data.state', 'ok')
        ->assertJsonPath('data.incidents.0.updates.0.message', 'Messages are flowing again.');
    hq('PUT', "status/incidents/{$id}", ['status' => 'monitoring', 'message' => 'Again?'])->assertStatus(409);
    hq('POST', 'status/incidents', ['title' => 'Bad cell', 'impact' => 'minor', 'cells' => ['nope'], 'message' => 'x x x x'])->assertStatus(422);

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('GET', 'status')->assertOk();
    hq('POST', 'status/incidents', ['title' => 'Nope nope', 'impact' => 'minor', 'cells' => [], 'message' => 'nope nope'])->assertForbidden();
});

it('quarantines a workspace only when a second person approves, keeps the evidence, and lifts it with a note (Sprint 31C)', function (): void {
    $asker = hqStaff('support');
    $approver = hqStaff('admin');
    hqSignIn($asker)->assertOk();
    $body = ['group_id' => $this->group, 'reason' => 'Many failed sign-ins from three countries overnight.', 'evidence' => 'Audit log 02:10–02:40; 340 failed sign-ins; ticket SUP-118.',
        'message' => 'We saw unusual sign-ins and are checking them. Your data is safe.'];
    $id = hq('POST', 'quarantines', $body)->assertCreated()->json('data.0.id');
    hq('POST', 'quarantines', $body)->assertStatus(409); // one at a time
    hq('POST', "quarantines/{$id}/approve")->assertForbidden()->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/second-person');
    hq('POST', "customers/{$this->group}/pause", ['reason' => 'shortcut'])->assertStatus(409);
    expect(collect($this->cellCalls)->filter(fn (Request $r): bool => str_ends_with($r->url(), '/status')))->toBeEmpty();

    hqSignIn($approver)->assertOk();
    $row = hq('POST', "quarantines/{$id}/approve")->assertOk()->json('data.0');
    expect($row)->toMatchArray(['status' => 'active', 'requested_by' => $asker->name, 'approved_by' => $approver->name, 'evidence' => $body['evidence']]);
    $call = collect($this->cellCalls)->last(fn (Request $r): bool => str_ends_with($r->url(), '/status'));
    expect($call['status'])->toBe('quarantined')->and($call['message'])->toBe($body['message'])
        ->and(DirectoryGroup::query()->find($this->group)?->status)->toBe('quarantined');

    hq('POST', "quarantines/{$id}/release", ['note' => 'short'])->assertStatus(422);
    hq('POST', "quarantines/{$id}/release", ['note' => 'Sign-ins were the owner travelling; password reset done.'])->assertOk()->assertJsonPath('data.0.status', 'released');
    expect(collect($this->cellCalls)->last(fn (Request $r): bool => str_ends_with($r->url(), '/status'))['status'])->toBe('active')
        ->and(HqAuditEvent::query()->whereIn('action', ['hq.quarantine.requested', 'hq.quarantine.approved', 'hq.quarantine.released'])->count())->toBe(3);

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('GET', 'quarantines')->assertOk();
    hq('POST', 'quarantines', $body)->assertForbidden();
});

it('logs a security compromise, tells the affected customers, and only closes with the Regulator step done (Sprint 31D)', function (): void {
    hqSignIn(hqStaff('support'))->assertOk();
    $body = ['title' => 'Backup bucket briefly public', 'found_at' => now()->subHours(3)->toIso8601String(),
        'what_happened' => 'A storage setting made one night’s backup readable from the internet for two hours.',
        'data_kinds' => 'Names, email addresses and cell numbers of staff', 'group_ids' => [$this->group], 'ours' => false, 'people_estimate' => 40,
        'what_to_do' => 'Warn your staff about phishing emails that use their names.'];
    hq('POST', 'security-compromises', [...$body, 'group_ids' => ['00000000-0000-7000-8000-000000000000']])->assertStatus(422);
    $id = hq('POST', 'security-compromises', $body)->assertCreated()->assertJsonPath('data.0.status', 'open')->json('data.0.id');

    hq('POST', "security-compromises/{$id}/close", ['note' => 'Fixed the bucket setting and rotated keys.'])->assertStatus(409)
        ->assertJsonPath('title', 'Tell the customers first');
    hq('POST', "security-compromises/{$id}/tell-customers")->assertOk()->assertJsonPath('data.0.customers_told', 1);
    $call = collect($this->cellCalls)->last(fn (Request $r): bool => str_contains($r->url(), "/groups/{$this->group}/security-notices/{$id}"));
    expect($call['data_kinds'])->toBe($body['data_kinds'])->and($call['what_to_do'])->toBe($body['what_to_do']);

    hq('POST', "security-compromises/{$id}/close", ['note' => 'Fixed the bucket setting and rotated keys.'])->assertStatus(409)->assertJsonPath('title', 'Regulator step missing');
    hq('POST', "security-compromises/{$id}/regulator", [])->assertStatus(422);
    hq('POST', "security-compromises/{$id}/regulator", ['not_needed' => 'The data is the customer’s; they report it as responsible party. We gave them the details.'])->assertOk();
    hq('POST', "security-compromises/{$id}/contain")->assertOk()->assertJsonPath('data.0.status', 'contained');
    hq('POST', "security-compromises/{$id}/close", ['note' => 'Fixed the bucket setting and rotated keys.'])->assertOk()->assertJsonPath('data.0.status', 'closed');
    expect(HqAuditEvent::query()->where('action', 'like', 'hq.security_compromise.%')->count())->toBe(5);

    hqSignIn(hqStaff('finance'))->assertOk();
    hq('GET', 'security-compromises')->assertOk()->assertJsonPath('data.0.title', 'Backup bucket briefly public');
    hq('POST', 'security-compromises', $body)->assertForbidden();
});

it('publishes our Information Officer for the website’s privacy page (Sprint 31D)', function (): void {
    hqSignIn(hqStaff('admin'))->assertOk();
    hq('PUT', 'platform/privacy', ['values' => ['officer_email' => 'not an email']])->assertUnprocessable();
    hq('PUT', 'platform/privacy', ['values' => ['officer_name' => 'Muzi Gatsheni', 'officer_email' => 'privacy@example.co.za', 'registration' => 'IR-2027-001']])->assertOk();
    $feed = app(PlatformSettings::class)->feed();
    expect($feed['privacy.officer_name'])->toBe('Muzi Gatsheni')->and($feed['privacy.officer_email'])->toBe('privacy@example.co.za');
    hq('POST', 'platform/privacy/test')->assertOk()->assertJsonPath('data.ok', true);
});

it('thanks, in What’s new, the people who chose to be named for what it ships (Sprint 46B)', function (): void {
    [$named, $quiet, $other] = [(string) Str::uuid7(), (string) Str::uuid7(), (string) Str::uuid7()];
    HqFeedback::create(['id' => $named, 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'idea', 'title' => 'Voice notes', 'votes' => 4, 'status' => 'done', 'credit' => 'Thandi at Ekasi iT Solutions']);
    HqFeedback::create(['id' => $quiet, 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'idea', 'title' => 'Voice notes too', 'votes' => 1, 'status' => 'done']);
    HqFeedback::create(['id' => $other, 'group_id' => $this->group, 'cell' => 'za-1', 'kind' => 'issue', 'title' => 'Slow board', 'votes' => 0, 'status' => 'done', 'credit' => 'Sipho at Julocode']);

    hqSignIn(hqStaff())->assertOk();
    $this->cellCalls = [];
    hq('POST', 'changelog', ['title' => 'Voice notes on jobs', 'body' => 'Hold the mic.', 'published_on' => '2027-03-08', 'feedback_ids' => [$named, $quiet, $other, $named]])->assertCreated();
    hq('POST', 'changelog', ['title' => 'Bad', 'body' => 'x', 'published_on' => '2027-03-08', 'feedback_ids' => ['nope']])->assertUnprocessable();

    $push = collect($this->cellCalls)->first(fn (Request $r): bool => str_ends_with($r->url(), '/platform/settings'));
    $entries = json_decode((string) $push['settings']['changelog'], true);
    expect($entries[0]['thanks'])->toBe(['Sipho at Julocode', 'Thandi at Ekasi iT Solutions']);
});

it('takes a security report from anyone, lets admins triage and reward it, and thanks the reporter if they agreed (Sprint 46B)', function (): void {
    Notification::fake();
    $shared = 'http://app.uwh.test/api/v1/security/';
    $report = ['name' => 'Lerato Researcher', 'email' => 'Lerato@Example.org', 'title' => 'Invoice link shows another customer', 'details' => str_repeat('Steps to reproduce the problem. ', 3), 'affected' => '/invoices/123', 'credit' => true];
    $this->postJson($shared.'reports', $report + ['website' => 'bot.example'])->assertUnprocessable();
    $this->postJson($shared.'reports', ['name' => 'X'] + $report)->assertUnprocessable();
    $ref = $this->postJson($shared.'reports', $report)->assertCreated()->json('data.reference');
    expect($ref)->toMatch('/^SEC-[A-Z0-9]{5}$/');
    Notification::assertSentTo(new AnonymousNotifiable, SecurityReportMail::class, fn (SecurityReportMail $n, array $c, AnonymousNotifiable $to): bool => $n->reference === $ref && $to->routes['mail'] === 'lerato@example.org' && $n->status === 'new');
    expect($this->getJson($shared.'thanks')->assertOk()->json('data.thanks'))->toBe([]);

    // Support staff don't see unfixed findings.
    hqSignIn(hqStaff('support'))->assertOk();
    hq('GET', 'security-reports')->assertForbidden();

    hqSignIn(hqStaff('admin'))->assertOk();
    $id = collect(hq('GET', 'security-reports?status=new')->assertOk()->json('data'))->firstWhere('reference', $ref)['id'];
    hq('PATCH', "security-reports/{$id}", ['status' => 'valid'])->assertStatus(422)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'needs-severity'));
    hq('PATCH', "security-reports/{$id}", ['status' => 'valid', 'severity' => 'high'])->assertOk()->assertJsonPath('data.reward_minor', 1500000);
    hq('PATCH', "security-reports/{$id}", ['status' => 'fixed', 'paid' => true, 'note' => 'Fixed in today’s release.'])->assertOk()->assertJsonPath('data.status', 'fixed');
    Notification::assertSentTo(new AnonymousNotifiable, SecurityReportMail::class, fn (SecurityReportMail $n): bool => $n->reference === $ref && $n->status === 'fixed');

    $thanks = $this->getJson($shared.'thanks')->json('data');
    expect($thanks['thanks'])->toHaveCount(1)
        ->and($thanks['thanks'][0])->toMatchArray(['name' => 'Lerato Researcher', 'severity' => 'high'])
        ->and(json_encode($thanks))->not->toContain('Invoice link')->not->toContain('lerato@')
        ->and($thanks['rewards']['critical'])->toBe(4000000);
});

it('limits how often one address can report', function (): void {
    Notification::fake();
    $report = ['name' => 'Bot', 'email' => 'bot@example.org', 'title' => 'Spam spam spam', 'details' => str_repeat('spam ', 10)];
    foreach (range(1, 5) as $i) {
        $this->postJson('http://app.uwh.test/api/v1/security/reports', $report)->assertCreated();
    }
    $this->postJson('http://app.uwh.test/api/v1/security/reports', $report)->assertStatus(429);
});

it('can save every integration listed in HQ, Stripe included (the save address takes every group)', function (): void {
    hqSignIn(hqStaff())->assertOk();
    foreach (array_keys(PlatformKeys::groups()) as $group) {
        expect(hq('PUT', "platform/{$group}", ['values' => []])->status())->not->toBe(404, "platform/{$group} can't be saved");
    }
    hq('PUT', 'platform/stripe', ['values' => ['secret_key' => 'pk_test_wrongkind']])->assertUnprocessable()->assertJsonValidationErrors(['values.secret_key']);
    hq('PUT', 'platform/stripe', ['values' => ['secret_key' => 'sk_test_'.str_repeat('a', 24)]])->assertOk();
});

it('lets HQ load a new year of SARS tax tables, refusing incomplete ones, and sends them to every cell', function (): void {
    hqSignIn(hqStaff())->assertOk();
    config(['uwh.payroll.tax_tables' => '']);
    $f = TaxYear::for('2027-03-01')->figures; // this year's figures, over 2028's dates

    hq('PUT', 'platform/payroll_tax', ['values' => ['tables' => 'not json']])->assertUnprocessable()->assertJsonValidationErrors(['values.tables']);
    hq('PUT', 'platform/payroll_tax', ['values' => ['tables' => json_encode(['2028' => ['from' => '2027-03-01', 'to' => '2028-02-29', 'brackets' => []]])]])
        ->assertUnprocessable()->assertJsonValidationErrors(['values.tables']);
    hq('PUT', 'platform/payroll_tax', ['values' => ['tables' => json_encode(['2028' => $f])]])->assertOk()->assertJsonPath('cells.reached', 1);
    $push = collect($this->cellCalls)->last(fn ($r) => str_ends_with($r->url(), '/internal/v1/platform/settings'));
    expect(json_decode($push['settings']['payroll_tax.tables'], true)['2028']['to'])->toBe('2028-02-29')
        ->and(PlatformConfig::MAP['payroll_tax.tables'])->toBe(['uwh.payroll.tax_tables']);
    hq('POST', 'platform/payroll_tax/test')->assertOk()->assertJsonPath('data.message', 'Loaded: tax years ending February 2028.');
});
