<?php

declare(strict_types=1);

use App\Modules\Home\Notifications\MorningSummaryMail;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    config(['uwh.inbox.whatsapp.app_secret' => 'meta-app-secret']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->julocode = $this->ws->companyId('Julocode');
    $this->muzi = $this->ws->owner;
    $this->muzi->forceFill(['name' => 'Muzi Dlamini', 'phone' => '+27820000001', 'phone_verified_at' => now()])->save();
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->sipho->forceFill(['name' => 'Sipho Dube'])->save();
    $this->juloDev = $this->ws->addMember('staff', 'Julocode');
    $this->sent = [];
    Http::fake(function (Request $r) {
        return match (true) {
            str_contains($r->url(), '/1234567890?') => Http::response(['display_phone_number' => '+27 82 555 0101', 'verified_name' => 'Gatsheni']),
            str_ends_with($r->url(), '/subscribed_apps') => Http::response(['success' => true]),
            str_ends_with($r->url(), '/messages') => (function () use ($r) {
                $this->sent[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.'.count($this->sent)]]]);
            })(),
            default => Http::response([], 500),
        };
    });
});

function seedWork(): void
{
    actAs(test()->ws, test()->supervisor);
    api('POST', 'jobs', ['company_id' => test()->ekasi, 'title' => 'Router swap', 'owner_id' => test()->sipho->id, 'due_at' => now()->subHour()->toIso8601String()])->assertCreated();
    api('POST', 'jobs', ['company_id' => test()->ekasi, 'title' => 'Printer', 'owner_id' => test()->sipho->id, 'due_at' => now('Africa/Johannesburg')->endOfDay()->subMinute()->utc()->toIso8601String()])->assertCreated();
    api('POST', 'jobs', ['company_id' => test()->ekasi, 'title' => 'Nobody has this yet', 'owner_id' => null])->assertCreated();
    actAs(test()->ws, test()->juloDev);
    api('POST', 'jobs', ['company_id' => test()->julocode, 'title' => 'App crash on login', 'owner_id' => test()->juloDev->id])->assertCreated();
}

it('gives each role its own dashboard, built only from what they may see', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'Africa/Johannesburg'));
    seedWork();

    actAs($this->ws, $this->sipho);
    $me = api('GET', 'dashboard')->assertOk()->json();
    expect($me['views'])->toBe(['me'])->and($me['view'])->toBe('me')
        ->and($me['jobs'])->toMatchArray(['open' => 2, 'overdue' => 1, 'due_today' => 1])
        ->and($me['overdue'][0]['title'])->toBe('Router swap');
    api('GET', 'dashboard?view=group')->assertForbidden();

    actAs($this->ws, $this->supervisor);
    $team = api('GET', 'dashboard')->assertOk()->json();
    expect($team['views'])->toBe(['me', 'team'])->and($team['view'])->toBe('team')->and($team['company_id'])->toBe($this->ekasi)
        ->and($team['jobs']['unassigned'])->toBe(1)
        ->and(collect($team['people'])->firstWhere('name', 'Sipho Dube'))->toMatchArray(['open' => 2, 'overdue' => 1]);
    api('GET', "dashboard?view=team&company_id={$this->julocode}")->assertForbidden();

    actAs($this->ws, $this->muzi);
    $group = api('GET', 'dashboard')->assertOk()->json();
    expect($group['view'])->toBe('group')->and($group['jobs']['open'])->toBe(4)
        ->and(collect($group['companies_table'])->pluck('open', 'name')->all())->toMatchArray(['Ekasi iT Solutions' => 3, 'Julocode' => 1]);
    $filtered = api('GET', "dashboard?view=group&company_id={$this->julocode}")->assertOk()->json();
    expect($filtered['jobs']['open'])->toBe(1)->and($filtered['companies_table'])->toHaveCount(1);
});

it('searches jobs, messages and documents, never showing other companies’ work', function (): void {
    seedWork();
    actAs($this->ws, $this->sipho);
    expect(collect(api('GET', 'search?q=router')->assertOk()->json('jobs'))->pluck('title')->all())->toBe(['Router swap']);
    expect(api('GET', 'search?q=EKA-')->json('jobs'))->toHaveCount(3);
    expect(api('GET', 'search?q=crash')->json('jobs'))->toBe([]);
    api('GET', 'search?q=a')->assertUnprocessable();

    actAs($this->ws, $this->muzi);
    expect(api('GET', 'search?q=crash')->json('jobs.0.title'))->toBe('App crash on login');
});

it('sends the morning summary on WhatsApp on weekdays, or by email without a confirmed number', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 06:30', 'Africa/Johannesburg')); // Monday
    seedWork();
    actAs($this->ws, $this->muzi);
    api('POST', 'inbox/mailboxes/whatsapp', ['company_id' => null, 'name' => 'Group WhatsApp', 'phone_number_id' => '1234567890', 'account_id' => '9876543210', 'access_token' => 'EAAG-system-user-token-0123456789'])->assertCreated();
    api('PUT', 'me/morning-summary', ['morning_summary' => true, 'channel' => 'whatsapp', 'hour' => 7])->assertOk()->assertJsonPath('data.whatsapp_ready', true);
    actAs($this->ws, $this->sipho);
    api('PUT', 'me/morning-summary', ['morning_summary' => true, 'channel' => 'whatsapp', 'hour' => 7])->assertOk()->assertJsonPath('data.whatsapp_ready', false);
    actAs($this->ws, $this->juloDev);
    api('GET', 'me/morning-summary')->assertJsonPath('data.morning_summary', false);

    $this->artisan('home:morning')->assertSuccessful();
    expect($this->sent)->toBe([]); // not 07:00 yet

    $this->travelTo(CarbonImmutable::parse('2027-03-01 07:05', 'Africa/Johannesburg'));
    $this->artisan('home:morning')->assertSuccessful();
    $template = collect($this->sent)->firstWhere('type', 'template');
    expect($template['to'])->toBe('27820000001')->and($template['template']['name'])->toBe('uwh_morning_summary');
    $text = $template['template']['components'][0]['parameters'][0]['text'];
    expect($text)->toStartWith('Good morning Muzi. Here’s today:')->toContain('Group: 0 jobs over their time target')->not->toContain("\n");
    Notification::assertSentTo($this->sipho, MorningSummaryMail::class, fn (MorningSummaryMail $n): bool => str_contains(implode(' ', $n->lines), 'Your jobs: 1 due today, 1 late, 2 open.'));

    // Once a day only; never at weekends.
    $this->artisan('home:morning')->assertSuccessful();
    expect(collect($this->sent)->where('type', 'template'))->toHaveCount(1);
    $this->travelTo(CarbonImmutable::parse('2027-03-06 07:05', 'Africa/Johannesburg'));
    $this->artisan('home:morning')->assertSuccessful();
    expect(collect($this->sent)->where('type', 'template'))->toHaveCount(1);

    // Preferences are private, even at the database.
    $this->ws->within(fn () => expect(DB::table('home_preferences')->count())->toBe(0));
});

it('adds a comment sent twice by an offline phone only once', function (): void {
    actAs($this->ws, $this->sipho);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Printer'])->json('data');
    $ref = (string) Str::uuid();
    $first = api('POST', "jobs/{$job['id']}/comments", ['body' => 'Fixed the tray', 'client_ref' => $ref])->assertCreated()->json('data.id');
    $again = api('POST', "jobs/{$job['id']}/comments", ['body' => 'Fixed the tray', 'client_ref' => $ref])->assertCreated()->json('data.id');
    expect($again)->toBe($first)->and(api('GET', "jobs/{$job['id']}")->json('data.comments'))->toHaveCount(1);
});

it('draws a 14-day trend and keeps each person’s chosen tiles', function (): void {
    actAs($this->ws, $this->muzi);
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00', 'Africa/Johannesburg'));
    api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Old one'])->assertCreated();
    $this->travelTo(CarbonImmutable::parse('2027-03-12 10:00', 'Africa/Johannesburg'));
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'New one'])->json('data');
    api('PATCH', "jobs/{$job['id']}", ['status' => 'done'])->assertOk();

    $trend = api('GET', 'dashboard?view=group')->assertOk()->json('trend');
    expect($trend)->toHaveCount(14)
        ->and(end($trend))->toBe(['date' => '2027-03-12', 'created' => 1, 'done' => 1])
        ->and($trend[11])->toBe(['date' => '2027-03-10', 'created' => 1, 'done' => 0]);

    api('PUT', 'me/preferences/dashboard', ['view' => 'group', 'tiles' => ['on_time', 'made-up']])->assertUnprocessable();
    api('PUT', 'me/preferences/dashboard', ['view' => 'group', 'tiles' => ['on_time', 'approvals', 'on_time']])->assertOk()
        ->assertJsonPath('data.dashboard_tiles.group', ['on_time', 'approvals']);
    api('PUT', 'me/preferences/dashboard', ['view' => 'group', 'tiles' => []])->assertOk();
    expect(api('GET', 'me/preferences')->json('data.dashboard_tiles'))->toBe([]);
});
