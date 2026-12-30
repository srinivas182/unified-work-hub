<?php

declare(strict_types=1);

use App\Modules\Bookings\Notifications\BookingNews;
use App\Support\Mail\DocumentEmail;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Support\Workspace;

/*
 * Sprint 43A (ADR-0121): a client books online (the done-when), with open
 * times from hours, notice, calendars and leave; their own link to move or
 * cancel; a reminder the day before; and the team's side.
 */

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Carbon::setTestNow(Carbon::parse('2027-02-01 08:00', 'Africa/Johannesburg')); // a Monday
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions']);
    $this->origin = 'http://'.$this->ws->host();
    $this->co = $this->ws->companyId('Ekasi iT Solutions');
    $this->admin = $this->ws->addMember('company_admin', 'Ekasi iT Solutions');
    $this->sipho = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    actAs($this->ws, $this->admin);
    api('PUT', "companies/{$this->co}/modules/bookings", ['on' => true])->assertOk();
    $this->service = collect(api('POST', 'bookings/services', ['company_id' => $this->co, 'name' => 'Laptop repair check', 'minutes' => 60, 'buffer_minutes' => 15,
        'price_minor' => 45_000, 'staff_ids' => [$this->sipho->id]])->assertCreated()->json('data.services'))->firstWhere('name', 'Laptop repair check');
    api('PUT', 'bookings/page', ['company_id' => $this->co, 'enabled' => true, 'hours' => ['1' => [['09:00', '12:00']], '2' => [['09:00', '12:00']]], 'notice_hours' => 2])->assertOk();
    auth()->forgetGuards();
});

afterEach(fn () => Carbon::setTestNow());

function pub(string $method, string $path, array $body = [])
{
    return test()->withHeader('Origin', test()->origin)->json($method, test()->ws->url($path), $body);
}

it('lets a client book online: open times, a job, the calendar, the staff member told and a confirmation', function (): void {
    $page = pub('GET', "book/{$this->co}")->assertOk()->json('data');
    expect($page['company']['name'])->toBe('Ekasi iT Solutions')->and($page['services'][0])->toMatchArray(['name' => 'Laptop repair check', 'minutes' => 60, 'price_minor' => 45_000]);

    // Monday: 2 hours' notice from 08:00 means 10:00 first; 60 minutes plus a 15-minute gap fit at 10:00 only before 12:00.
    $slots = pub('GET', "book/{$this->co}/slots?service_id={$this->service['id']}&date=2027-02-01")->assertOk()->json('data');
    expect(array_column($slots['slots'], 'time'))->toBe(['10:00', '10:30', '11:00'])->and($slots['days'])->toContain('2027-02-01', '2027-02-02')->not->toContain('2027-02-03');

    $made = pub('POST', "book/{$this->co}", ['service_id' => $this->service['id'], 'at' => $slots['slots'][0]['at'], 'name' => 'Thandi Mokoena',
        'email' => 'thandi@example.co.za', 'phone' => '082 555 0101', 'note' => 'Screen flickers'])->assertCreated()->json('data');
    expect($made)->toMatchArray(['service' => 'Laptop repair check', 'status' => 'booked', 'with' => explode(' ', $this->sipho->name)[0], 'can_change' => true])
        ->and($made['manage_url'])->toStartWith($this->origin.'/booking/');
    Notification::assertSentTo($this->sipho, BookingNews::class, fn ($n) => $n->sentence() === 'New booking: Laptop repair check with Thandi Mokoena, Mon 1 Feb, 10:00');
    Mail::assertSent(DocumentEmail::class, fn ($m) => $m->hasTo('thandi@example.co.za') && $m->subjectLine === 'Booked: Laptop repair check on Monday 1 February, 10:00');
    $this->ws->within(function (): void {
        $b = DB::table('bookings')->first();
        expect(DB::table('work_jobs')->where('id', $b->job_id)->value('title'))->toBe('Laptop repair check: Thandi Mokoena')
            ->and(DB::table('calendar_events')->where('id', $b->calendar_event_id)->value('organiser_id'))->toBe($this->sipho->id);
    });
    // 10:00 is gone; with the 15-minute gap, 10:30 and 11:00 are too (they'd end inside 11:15).
    expect(array_column(pub('GET', "book/{$this->co}/slots?service_id={$this->service['id']}&date=2027-02-01")->json('data.slots'), 'time'))->toBe([]);
    pub('POST', "book/{$this->co}", ['service_id' => $this->service['id'], 'at' => $slots['slots'][0]['at'], 'name' => 'Late', 'phone' => '082 000 0000'])
        ->assertStatus(409)->assertJsonPath('title', 'That time just went');
});

it('keeps people out of times they’re busy or away, and asks for what the page needs', function (): void {
    actAs($this->ws, $this->admin);
    $this->ws->within(fn () => DB::table('leave_requests')->insert(['id' => (string) Str::uuid7(), 'group_id' => $this->ws->group->id, 'company_id' => $this->co,
        'staff_record_id' => (string) Str::uuid7(), 'user_id' => $this->sipho->id, 'leave_type_id' => (string) Str::uuid7(),
        'starts_on' => '2027-02-02', 'ends_on' => '2027-02-02', 'days' => 1, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]));
    auth()->forgetGuards();
    expect(pub('GET', "book/{$this->co}/slots?service_id={$this->service['id']}&date=2027-02-02")->json('data.slots'))->toBe([]);
    pub('POST', "book/{$this->co}", ['service_id' => $this->service['id'], 'at' => '2027-02-01T10:00:00+02:00', 'name' => 'No phone', 'email' => 'a@b.co'])
        ->assertUnprocessable()->assertJsonPath('errors.phone.0', 'Add a cell number so we can reach you.');
    pub('POST', "book/{$this->co}", ['service_id' => $this->service['id'], 'at' => '2027-02-01T10:00:00+02:00', 'name' => 'Bot', 'phone' => '0825550101', 'website' => 'spam'])
        ->assertUnprocessable();
});

it('gives the client their own link to move or cancel, and reminds them the day before', function (): void {
    $slots = pub('GET', "book/{$this->co}/slots?service_id={$this->service['id']}&date=2027-02-02")->json('data.slots');
    $made = pub('POST', "book/{$this->co}", ['service_id' => $this->service['id'], 'at' => $slots[0]['at'], 'name' => 'Thandi', 'email' => 'thandi@example.co.za', 'phone' => '0825550101'])->json('data');
    $token = substr($made['manage_url'], strrpos($made['manage_url'], '/') + 1);
    expect(pub('GET', "booking-links/{$token}")->json('data.status'))->toBe('booked');

    // Move to 11:00 the same day; the old time opens again.
    $moved = pub('POST', "booking-links/{$token}/move", ['at' => '2027-02-02T11:00:00+02:00'])->assertOk()->json('data');
    expect(Carbon::parse($moved['starts_at'])->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('11:00')
        ->and(array_column(pub('GET', "book/{$this->co}/slots?service_id={$this->service['id']}&date=2027-02-02")->json('data.slots'), 'time'))->toContain('09:00');

    // The hourly run sends the reminder 24 hours before, once, with nobody typing anything.
    Carbon::setTestNow(Carbon::parse('2027-02-01 11:05', 'Africa/Johannesburg'));
    Artisan::call('bookings:remind');
    Artisan::call('bookings:remind');
    Mail::assertSent(DocumentEmail::class, fn ($m) => str_starts_with($m->subjectLine, 'Reminder: Laptop repair check tomorrow at 11:00'));
    expect(Mail::sent(DocumentEmail::class, fn ($m) => str_starts_with($m->subjectLine, 'Reminder'))->count())->toBe(1);

    expect(pub('POST', "booking-links/{$token}/cancel")->json('data.status'))->toBe('cancelled');
    Notification::assertSentTo($this->sipho, BookingNews::class, fn ($n) => $n->kind === 'cancelled');
    pub('GET', 'booking-links/'.str_repeat('x', 48))->assertNotFound();
});

it('lets the team see bookings and book clients in, and keeps another workspace out', function (): void {
    actAs($this->ws, $this->sipho);
    api('PUT', 'bookings/page', ['company_id' => $this->co, 'enabled' => false])->assertForbidden();
    $made = api('POST', 'bookings', ['company_id' => $this->co, 'service_id' => $this->service['id'], 'at' => '2027-02-01T09:00:00+02:00', 'name' => 'Walk-in client', 'phone' => '0825550199'])
        ->assertCreated()->json('data'); // the team can book inside the notice period
    expect($made['status'])->toBe('booked');
    expect(api('GET', "bookings?company_id={$this->co}&from=2027-02-01")->json('data.0'))->toMatchArray(['name' => 'Walk-in client', 'via' => 'staff']);

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("bookings?company_id={$this->co}"))->assertForbidden();
    // The page is per workspace: another workspace's address doesn't show this company's page.
    $this->withHeader('Origin', 'http://'.$other->host())->getJson($other->url("book/{$this->co}"))->assertNotFound();
    $other->within(fn () => expect(DB::table('bookings')->count())->toBe(0));
});

it('opens the booking page for a visitor with no account, on the group’s own address', function (): void {
    // A real visitor arrives with no tenant context left over from a signed-in request.
    app(TenantContextManager::class)->clear();
    pub('GET', "book/{$this->co}")->assertOk()->assertJsonPath('data.company.name', 'Ekasi iT Solutions');

    app(TenantContextManager::class)->clear();
    pub('GET', 'book/'.$this->ws->companies['Gatsheni Holdings'])->assertForbidden(); // switched off there
});
