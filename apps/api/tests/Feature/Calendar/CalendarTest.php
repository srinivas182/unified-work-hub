<?php

declare(strict_types=1);

use App\Modules\Calendar\Jobs\SyncCalendar;
use App\Modules\Calendar\Models\CalendarConnection;
use App\Modules\Calendar\Notifications\YouWereBooked;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\Workspace;

beforeEach(function (): void {
    Notification::fake();
    config(['uwh.inbox.microsoft.client_id' => 'ms-client', 'uwh.inbox.microsoft.client_secret' => 'ms-secret']);
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->supervisor = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->tech = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->julo = $this->ws->addMember('staff', 'Julocode');
    $this->graph = ['created' => [], 'patched' => [], 'deleted' => [], 'delta' => ['value' => [], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=1']];

    Http::fake(function (Request $r) {
        $url = $r->url();

        return match (true) {
            str_starts_with($url, 'https://login.microsoftonline.com/') => Http::response(['access_token' => 'ms-token', 'refresh_token' => 'r', 'expires_in' => 3600]),
            str_contains($url, 'graph.microsoft.com/v1.0/me?') => Http::response(['mail' => 'tech@ekasi.co.za']),
            str_contains($url, '/calendarView/delta') => Http::response($this->graph['delta']),
            $r->method() === 'POST' && str_ends_with($url, '/me/events') => (function () use ($r) {
                $this->graph['created'][] = $r->data();

                return Http::response(['id' => 'ext-'.count($this->graph['created'])]);
            })(),
            $r->method() === 'PATCH' && str_contains($url, '/me/events/') => (function () use ($r, $url) {
                $this->graph['patched'][] = [basename(parse_url($url, PHP_URL_PATH)), $r->data()];

                return Http::response(['id' => basename(parse_url($url, PHP_URL_PATH))]);
            })(),
            $r->method() === 'DELETE' && str_contains($url, '/me/events/') => (function () use ($url) {
                $this->graph['deleted'][] = basename(parse_url($url, PHP_URL_PATH));

                return Http::response(null, 204);
            })(),
            default => Http::response(['error' => 'unexpected '.$url], 500),
        };
    });
});

function connectOutlook(User $user): void
{
    actAs(test()->ws, $user);
    $url = api('POST', 'calendar/connection', ['provider' => 'microsoft'])->assertOk()->json('url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($q['scope'])->toContain('Calendars.ReadWrite')->and($q['redirect_uri'])->toBe('https://app.uwh.test/api/v1/calendar/oauth/relay');
    $target = test()->get('http://app.uwh.test/api/v1/calendar/oauth/relay?'.http_build_query(['state' => $q['state'], 'code' => 'c']))->headers->get('Location');
    $done = test()->withHeader('Origin', test()->origin)->get(str_replace('https://', 'http://', (string) $target))->headers->get('Location');
    expect($done)->toContain('/settings/calendar?connect=done');
}

function calendarJob(): array
{
    return api('POST', 'jobs', ['company_id' => test()->ekasi, 'title' => 'Server room install', 'owner_id' => test()->tech->id, 'due_at' => now()->addDays(3)->toIso8601String()])->assertCreated()->json('data');
}

it('books a site visit on a job: the technician is told, the job shows it, and it lands in their Outlook', function (): void {
    connectOutlook($this->tech);
    actAs($this->ws, $this->supervisor);
    $job = calendarJob();
    $start = now()->addDay()->setTime(9, 0)->utc();

    $event = api('POST', 'calendar/events', [
        'kind' => 'site_visit', 'job_id' => $job['id'], 'starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHours(2)->toIso8601String(),
        'location' => '12 Vilakazi St, Soweto', 'attendees' => [$this->tech->id], 'guests' => [['name' => 'Thandi', 'email' => 'thandi@client.co.za']],
    ])->assertCreated()->json('data');
    expect($event)->toMatchArray(['kind' => 'site_visit', 'title' => 'EKA-1: Server room install', 'job_id' => $job['id'], 'company_id' => $this->ekasi]);

    Notification::assertSentTo($this->tech, YouWereBooked::class);
    expect($this->graph['created'])->toHaveCount(1)
        ->and($this->graph['created'][0]['subject'])->toBe('EKA-1: Server room install')
        ->and($this->graph['created'][0]['location']['displayName'])->toBe('12 Vilakazi St, Soweto')
        ->and($this->graph['created'][0]['start']['dateTime'])->toBe($start->format('Y-m-d\TH:i:s'));
    expect(collect(api('GET', "jobs/{$job['id']}")->json('data.activity'))->pluck('type'))->toContain('visit_booked');
    expect(api('GET', 'calendar/events?'.http_build_query(['from' => $start->copy()->subDay()->toIso8601String(), 'to' => $start->copy()->addDay()->toIso8601String(), 'job_id' => $job['id']]))->json('events'))->toHaveCount(1);

    // Moved: their Outlook entry is updated, not duplicated. Cancelled: removed.
    api('PATCH', "calendar/events/{$event['id']}", ['starts_at' => $start->copy()->addHour()->toIso8601String(), 'ends_at' => $start->copy()->addHours(3)->toIso8601String()])->assertOk();
    expect($this->graph['patched'])->toHaveCount(1)->and($this->graph['patched'][0][0])->toBe('ext-1')->and($this->graph['created'])->toHaveCount(1);
    api('DELETE', "calendar/events/{$event['id']}")->assertNoContent();
    expect($this->graph['deleted'])->toBe(['ext-1']);
});

it('lets staff book only their own time and see colleagues only in their company', function (): void {
    actAs($this->ws, $this->tech);
    $start = now()->addDay()->setTime(14, 0);
    api('POST', 'calendar/events', ['starts_at' => $start->toIso8601String(), 'attendees' => [$this->supervisor->id]])->assertForbidden();
    $own = api('POST', 'calendar/events', ['title' => 'Stand-up', 'company_id' => $this->ekasi, 'starts_at' => $start->toIso8601String()])->assertCreated()->json('data');
    api('PUT', "calendar/events/{$own['id']}/notes", ['notes' => 'Agreed: order cables'])->assertOk()->assertJsonPath('data.notes', 'Agreed: order cables');

    $range = 'from='.urlencode(now()->toIso8601String()).'&to='.urlencode(now()->addDays(2)->toIso8601String());
    actAs($this->ws, $this->supervisor);
    expect(api('GET', "calendar/events?{$range}&people[]={$this->tech->id}")->json('events.0.title'))->toBe('Stand-up');
    actAs($this->ws, $this->julo);
    expect(api('GET', "calendar/events?{$range}&people[]={$this->tech->id}")->json('events'))->toBe([]);
    api('GET', "calendar/events/{$own['id']}")->assertNotFound();
    api('GET', 'calendar/events?from=2026-01-01&to=2026-06-01')->assertUnprocessable();
});

it('brings changes in: the organiser’s moves count, their own appointments show as busy to others', function (): void {
    connectOutlook($this->supervisor);
    actAs($this->ws, $this->supervisor);
    $start = now()->addDays(2)->setTime(10, 0)->utc();
    $event = api('POST', 'calendar/events', ['title' => 'Client review', 'company_id' => $this->ekasi, 'starts_at' => $start->toIso8601String()])->json('data');

    $this->graph['delta'] = ['value' => [
        ['id' => 'ext-1', 'subject' => 'Client review (moved)', 'start' => ['dateTime' => $start->copy()->addHours(2)->format('Y-m-d\TH:i:s.0000000')], 'end' => ['dateTime' => $start->copy()->addHours(3)->format('Y-m-d\TH:i:s.0000000')], 'isAllDay' => false],
        ['id' => 'dentist', 'subject' => 'Dentist', 'start' => ['dateTime' => $start->copy()->addDay()->format('Y-m-d\TH:i:s')], 'end' => ['dateTime' => $start->copy()->addDay()->addHour()->format('Y-m-d\TH:i:s')], 'isAllDay' => false],
    ], '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=2'];
    $id = asPerson($this->ws, $this->supervisor->id, fn () => CalendarConnection::query()->value('id'));
    SyncCalendar::dispatchSync($this->ws->group->id, $this->supervisor->id, (string) $id);

    $moved = api('GET', "calendar/events/{$event['id']}")->json('data');
    expect($moved['title'])->toBe('Client review (moved)')->and(substr($moved['starts_at'], 11, 5))->toBe($start->copy()->addHours(2)->format('H:i'));
    $range = 'from='.urlencode(now()->toIso8601String()).'&to='.urlencode(now()->addDays(5)->toIso8601String());
    expect(collect(api('GET', "calendar/events?{$range}")->json('events'))->pluck('title'))->toContain('Dentist');

    actAs($this->ws, $this->tech);
    $theirs = collect(api('GET', "calendar/events?{$range}&people[]={$this->supervisor->id}")->json('events'));
    expect($theirs->firstWhere('kind', 'busy'))->toMatchArray(['title' => 'Busy', 'location' => null])
        ->and($theirs->pluck('title'))->not->toContain('Dentist');
    // Calendar connections are private to their owner.
    expect(asPerson($this->ws, $this->tech->id, fn () => CalendarConnection::query()->count()))->toBe(0);
});

it('puts the owner’s job deadlines in their calendar and takes them out when done', function (): void {
    connectOutlook($this->tech);
    actAs($this->ws, $this->supervisor);
    $job = calendarJob();
    $id = asPerson($this->ws, $this->tech->id, fn () => CalendarConnection::query()->value('id'));
    SyncCalendar::dispatchSync($this->ws->group->id, $this->tech->id, (string) $id);
    expect(collect($this->graph['created'])->pluck('subject'))->toContain('Due: EKA-1 Server room install');

    api('PATCH', "jobs/{$job['id']}", ['status' => 'done'])->assertOk();
    SyncCalendar::dispatchSync($this->ws->group->id, $this->tech->id, (string) $id);
    expect($this->graph['deleted'])->not->toBeEmpty();

    actAs($this->ws, $this->tech);
    $range = 'from='.urlencode(now()->toIso8601String()).'&to='.urlencode(now()->addDays(5)->toIso8601String());
    expect(api('GET', "calendar/events?{$range}")->json('deadlines'))->toBe([]);
    api('PATCH', 'calendar/connection', ['sync_deadlines' => false])->assertOk()->assertJsonPath('connection.sync_deadlines', false);
    api('DELETE', 'calendar/connection')->assertNoContent();
    expect(api('GET', 'calendar/connection')->json('connection'))->toBeNull();
});
