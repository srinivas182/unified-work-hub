<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountAlreadyExists;
use App\Modules\Identity\Notifications\ConfirmKeepHub;
use App\Modules\Organisation\Models\Group;
use App\Modules\Setup\Models\NudgeDue;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * Sprint 30A (ADR-0078): "build my hub" from the website. A visitor describes
 * their business and lands in a working hub, with no email until they want
 * to keep it; hubs nobody keeps are paused after three days.
 */
beforeEach(function (): void {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2027-03-01 10:00', 'Africa/Johannesburg'));
});

afterEach(fn () => Carbon::setTestNow());

/** Builds a demo hub from the website and signs in to it; returns its origin. */
function buildDemo(string $words = 'We fix laptops and networks for small offices in Soweto.'): string
{
    $made = test()->postJson(sharedUrl('website/demo'), ['description' => $words, 'company_name' => 'Ekasi iT', 'website' => ''])->assertCreated();
    $origin = 'http://'.parse_url((string) $made->json('workspace_url'), PHP_URL_HOST);
    test()->withHeader('Origin', $origin)->postJson($origin.'/api/v1/auth/handoff', ['code' => $made->json('handoff_code')])->assertOk();

    return $origin;
}

it('builds a working hub from a few sentences with no email, ready to check', function (): void {
    $origin = buildDemo();
    $me = $this->withHeader('Origin', $origin)->getJson($origin.'/api/v1/me')->assertOk()->json('data');
    expect($me['demo'])->toBeTrue()->and($me['workspace']['name'])->toBe('Ekasi iT');
    $this->withHeader('Origin', $origin)->getJson($origin.'/api/v1/setup/getting-started')
        ->assertJsonPath('data.description', 'We fix laptops and networks for small offices in Soweto.');

    expect(DB::table('setup_demo_due')->sole()->pause_on)->toBe('2027-03-04')
        ->and(NudgeDue::query()->count())->toBe(0); // no email to send tips to
});

it('turns bots away and limits how many hubs one address builds', function (): void {
    $this->postJson(sharedUrl('website/demo'), ['description' => 'We sell spam everywhere online.', 'website' => 'http://bot.example'])->assertUnprocessable();
    $this->postJson(sharedUrl('website/demo'), ['description' => 'short', 'website' => ''])->assertUnprocessable();
    foreach (range(1, 3) as $i) {
        $this->postJson(sharedUrl('website/demo'), ['description' => "Business number {$i} that fixes things.", 'website' => ''])->assertCreated();
    }
    $this->postJson(sharedUrl('website/demo'), ['description' => 'One more business that fixes things.', 'website' => ''])->assertStatus(429);
});

it('keeps the hub once the email is confirmed, and never says whether the address has an account', function (): void {
    $origin = buildDemo();
    User::factory()->create(['email' => 'taken@example.co.za']);
    $this->withHeader('Origin', $origin)->postJson($origin.'/api/v1/me/keep', ['name' => 'Muzi', 'email' => 'taken@example.co.za', 'password' => 'a long passphrase for testing'])
        ->assertStatus(202)->assertExactJson(['status' => 'check_email']);
    Notification::assertSentTo(new AnonymousNotifiable, AccountAlreadyExists::class);

    $this->withHeader('Origin', $origin)->postJson($origin.'/api/v1/me/keep', ['name' => 'Muzi Dlamini', 'email' => 'Muzi@Ekasi.co.za', 'password' => 'a long passphrase for testing'])
        ->assertStatus(202)->assertExactJson(['status' => 'check_email']);
    $token = null;
    Notification::assertSentTo(new AnonymousNotifiable, ConfirmKeepHub::class, function (ConfirmKeepHub $n, array $c, AnonymousNotifiable $to) use (&$token, $origin): bool {
        parse_str((string) parse_url($n->url, PHP_URL_QUERY), $q);
        $token = $q['token'] ?? null;

        return $to->routes['mail'] === 'muzi@ekasi.co.za' && str_starts_with($n->url, str_replace('http://', 'https://', $origin).'/keep?token=');
    });
    $this->withHeader('Origin', $origin)->postJson($origin.'/api/v1/me/keep/confirm', ['token' => 'wrong'])->assertUnprocessable();
    $this->withHeader('Origin', $origin)->postJson($origin.'/api/v1/me/keep/confirm', ['token' => $token])->assertOk()->assertJsonPath('status', 'kept');

    $me = $this->withHeader('Origin', $origin)->getJson($origin.'/api/v1/me')->json('data');
    expect($me['demo'])->toBeFalse()->and($me['user']['name'])->toBe('Muzi Dlamini')->and($me['user']['email'])->toBe('muzi@ekasi.co.za')
        ->and(DB::table('setup_demo_due')->count())->toBe(0)
        ->and(NudgeDue::query()->sole()->remind_on->toDateString())->toBe('2027-03-02');
    // Already theirs: nothing more to keep.
    $this->withHeader('Origin', $origin)->postJson($origin.'/api/v1/me/keep', ['name' => 'Muzi', 'email' => 'other@example.co.za', 'password' => 'a long passphrase for testing'])->assertStatus(409);
});

it('pauses a demo hub nobody kept after three days, and leaves kept hubs alone', function (): void {
    buildDemo();
    $group = (string) DB::table('setup_demo_due')->value('group_id');
    Carbon::setTestNow(Carbon::parse('2027-03-03 03:10', 'Africa/Johannesburg'));
    $this->artisan('setup:pause-demos')->expectsOutput('Paused 0 demo hubs.');
    Carbon::setTestNow(Carbon::parse('2027-03-04 03:10', 'Africa/Johannesburg'));
    $this->artisan('setup:pause-demos')->expectsOutput('Paused 1 demo hubs.');
    expect(app(TenantContextManager::class)->run(new TenantContext($group), fn () => Group::query()->sole()->status))->toBe(Group::STATUS_SUSPENDED);
});

it('shows the packages on sale for the website’s prices', function (): void {
    config(['uwh.website.packages' => json_encode([['key' => 'starter', 'name' => 'Starter', 'description' => 'Jobs and inbox', 'price_per_seat' => 19900, 'min_seats' => 1, 'modules' => ['desk'], 'trial_days' => 14]])]);
    $this->getJson(sharedUrl('sign-up/options'))->assertOk()->assertJsonPath('data.packages.0.name', 'Starter')->assertJsonPath('data.packages.0.price_per_seat', 19900);
});
