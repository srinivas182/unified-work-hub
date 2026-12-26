<?php

declare(strict_types=1);

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\ControlPlane\Models\FinderEntry;
use App\Modules\Hq\Models\BillingAccount;
use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Subscription;
use App\Modules\Hq\Notifications\DataDeletionNotice;
use App\Modules\Hq\Services\CancelledData;
use App\Modules\Hq\Services\CustomerAccount;
use App\Support\Http\ProblemException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * Sprint 53I (ADR-0149): 90 days after a package is cancelled, the workspace
 * is deleted, after an email about 30 days before and a last one 7 days
 * before. One HQ switch, on by default; off, nothing is emailed or deleted.
 * The cell is faked here; its side is in CancelledWorkspaceEraseTest.
 */
beforeEach(function (): void {
    Notification::fake();
    $this->cellCalls = [];
    Http::fake(['za-1.example/*' => function (Request $r) {
        if (str_contains($r->url(), '/erase')) {
            if ($this->cellRefuses ?? false) {
                return Http::response(['detail' => 'Only a cancelled workspace can be deleted.'], 409);
            }
            $this->cellCalls[] = $r->url().' '.$r['confirm'];
        }

        return Http::response(['data' => ['rows' => true, 'files' => 12]]);
    }]);
    Carbon::setTestNow(Carbon::parse('2027-04-01 03:10', 'Africa/Johannesburg'));
    $this->edgeDeletes = [];
    $test = $this;
    $this->app->instance(EdgeRoutePublisher::class, new class($test) implements EdgeRoutePublisher
    {
        public function __construct(private object $test) {}

        public function put(string $host, array $route): void {}

        public function delete(string $host): void
        {
            $this->test->edgeDeletes[] = $host;
        }
    });
    $cell = Cell::create(['key' => 'za-1', 'region' => 'fra1', 'origin_url' => 'https://za-1.example', 'signing_key' => Str::random(64)]);
    $this->package = Package::create(['key' => 'starter', 'version' => 1, 'name' => 'Starter', 'status' => 'published', 'modules' => [], 'features' => [],
        'price_per_seat_minor' => 19900, 'currency' => 'ZAR', 'min_seats' => 1, 'guests_free' => true, 'limits' => [], 'trial_days' => 14]);
    $make = function (string $slug, string $status) use ($cell): string {
        $id = (string) Str::uuid7();
        DirectoryGroup::create(['group_id' => $id, 'cell_id' => $cell->id, 'slug' => $slug, 'status' => 'active', 'name' => ucfirst($slug), 'companies' => 1]);
        DirectoryHost::create(['host' => "{$slug}.uwh.test", 'group_id' => $id, 'is_primary' => true]);
        FinderEntry::create(['identifier_hash' => hash('sha256', $slug), 'group_id' => $id]);
        BillingAccount::query()->forceCreate(['group_id' => $id, 'method' => 'card', 'card_token' => 'tok_'.$slug, 'card_label' => 'Visa •••• 4081', 'email' => "{$slug}@example.co.za", 'billing_name' => ucfirst($slug).' (Pty) Ltd']);
        app(CustomerAccount::class)->subscribe($id, $this->package->id, 1, $status, null);

        return $id;
    };
    Carbon::setTestNow(Carbon::parse('2027-01-01 09:00', 'Africa/Johannesburg'));
    $this->gone = $make('kasi-cafe', 'cancelled');
    $this->paying = $make('ekasi', 'active');
    Carbon::setTestNow(Carbon::parse('2027-04-01 03:10', 'Africa/Johannesburg'));
    $this->hqOffset = -1;
});

afterEach(fn () => Carbon::setTestNow());

function on(string $date): array
{
    Carbon::setTestNow(Carbon::parse("{$date} 03:10", 'Africa/Johannesburg'));

    return app(CancelledData::class)->run();
}

function retentionStaff(string $role): void
{
    $staff = HqStaff::create(['name' => ucfirst($role).' Person', 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, [0, 1, -1][++test()->hqOffset % 3])])->assertOk();
}

function retentionHq(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

it('emails 30 days before, again 7 days before, then deletes on day 90, and leaves paying customers alone', function (): void {
    expect(Subscription::query()->where('group_id', $this->gone)->value('cancelled_on'))->not->toBeNull();

    expect(on('2027-03-01'))->toMatchArray(['warned' => 0, 'deleted' => 0]); // day 59
    expect(on('2027-03-02'))->toMatchArray(['warned' => 1]);               // day 60: first email
    Notification::assertSentOnDemand(DataDeletionNotice::class, fn (DataDeletionNotice $n, array $c, object $to) => $n->which === 'first'
        && $n->deletesOn === '2027-04-01' && $to->routes['mail'] === 'kasi-cafe@example.co.za');
    expect(on('2027-03-24'))->toMatchArray(['final' => 0]);
    expect(on('2027-03-25'))->toMatchArray(['final' => 1]);                // 7 days before
    expect(on('2027-03-31'))->toMatchArray(['deleted' => 0]);
    expect($this->cellCalls)->toBe([]);

    expect(on('2027-04-01'))->toMatchArray(['deleted' => 1, 'failed' => []]);
    expect($this->cellCalls)->toBe(["https://za-1.example/internal/v1/groups/{$this->gone}/erase {$this->gone}"]);

    $group = DirectoryGroup::query()->findOrFail($this->gone);
    expect($group->status)->toBe('deleted')->and($group->slug)->not->toBe('kasi-cafe')
        ->and(DirectoryHost::query()->where('group_id', $this->gone)->count())->toBe(0)
        ->and(FinderEntry::query()->where('group_id', $this->gone)->count())->toBe(0)
        ->and($this->edgeDeletes)->toBe(['kasi-cafe.uwh.test']);
    $account = BillingAccount::query()->findOrFail($this->gone);
    expect($account->card_token)->toBeNull()->and($account->billing_name)->toBe('Kasi-cafe (Pty) Ltd'); // invoices still name them
    expect(Subscription::query()->where('group_id', $this->gone)->value('data_deleted_at'))->not->toBeNull()
        ->and(HqAuditEvent::query()->where('action', 'hq.retention.workspace_deleted')->where('subject_id', $this->gone)->exists())->toBeTrue();

    // The paying customer is untouched, and nothing runs twice.
    expect(DirectoryGroup::query()->findOrFail($this->paying)->status)->toBe('active')
        ->and(BillingAccount::query()->findOrFail($this->paying)->card_token)->toBe('tok_ekasi');
    expect(on('2027-04-02'))->toMatchArray(['deleted' => 0]);
    app(CustomerAccount::class)->subscribe($this->paying, $this->package->id, 1, 'active', null);
    expect(fn () => app(CustomerAccount::class)->subscribe($this->gone, $this->package->id, 1, 'active', null))->toThrow(ProblemException::class);
});

it('deletes nothing and emails nobody while HQ’s switch is off; back on, the full notice comes first', function (): void {
    retentionStaff('owner');
    expect(retentionHq('GET', 'cancelled-data')->assertOk()->json('data.on'))->toBeTrue(); // on by default
    retentionHq('PUT', 'cancelled-data', ['on' => false])->assertOk()->assertJsonPath('data.on', false)
        ->assertJsonPath('data.workspaces.0.state', 'kept');
    expect(HqAuditEvent::query()->where('action', 'hq.retention.delete_cancelled_off')->exists())->toBeTrue();

    expect(on('2027-06-01'))->toMatchArray(['on' => false, 'warned' => 0, 'deleted' => 0]);
    Artisan::call('hq:delete-cancelled-data');
    expect(Artisan::output())->toContain('Switched off');
    Notification::assertNothingSent();
    expect($this->cellCalls)->toBe([]);

    // Long past day 90 when it's switched back on: an email first, the date 30 days on.
    retentionStaff('admin');
    retentionHq('PUT', 'cancelled-data', ['on' => true])->assertOk();
    expect(on('2027-06-02'))->toMatchArray(['warned' => 1, 'deleted' => 0]);
    expect(retentionHq('GET', 'cancelled-data')->json('data.workspaces.0'))->toMatchArray(['deletes_on' => '2027-07-02', 'state' => 'warned']);
    expect(on('2027-06-25'))->toMatchArray(['final' => 1]);
    expect(on('2027-07-01'))->toMatchArray(['deleted' => 0]);
    expect(on('2027-07-02'))->toMatchArray(['deleted' => 1]);
});

it('starts again if they come back before the date, and keeps the switch to HQ owners and admins', function (): void {
    on('2027-03-02');
    app(CustomerAccount::class)->subscribe($this->gone, $this->package->id, 1, 'active', null);
    $sub = Subscription::query()->where('group_id', $this->gone)->firstOrFail();
    expect([$sub->cancelled_on, $sub->deletion_warned_on])->toBe([null, null]);
    expect(on('2027-05-01'))->toMatchArray(['deleted' => 0]);

    // Cancelled again: the 90 days count from today.
    app(CustomerAccount::class)->subscribe($this->gone, $this->package->id, 1, 'cancelled', null);
    expect(Subscription::query()->where('group_id', $this->gone)->value('cancelled_on')->toDateString())->toBe('2027-05-01');

    foreach (['support', 'finance'] as $role) {
        retentionStaff($role);
        retentionHq('GET', 'cancelled-data')->assertForbidden();
        retentionHq('PUT', 'cancelled-data', ['on' => false])->assertForbidden();
    }
    expect(app(CancelledData::class)->enabled())->toBeTrue();
});

it('tries again the next day if the cell can’t delete, changing nothing meanwhile', function (): void {
    $this->cellRefuses = true;
    foreach (['2027-03-02', '2027-03-25'] as $d) {
        on($d);
    }
    expect(on('2027-04-01'))->toMatchArray(['deleted' => 0, 'failed' => [$this->gone]]);
    expect(DirectoryGroup::query()->findOrFail($this->gone)->status)->toBe('active')
        ->and(DirectoryHost::query()->where('group_id', $this->gone)->count())->toBe(1)
        ->and(Subscription::query()->where('group_id', $this->gone)->value('data_deleted_at'))->toBeNull();
});
