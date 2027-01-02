<?php

declare(strict_types=1);

require_once __DIR__.'/helpers.php';

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Leave\Events\LeaveRequested;
use App\Modules\Leave\Notifications\LeaveNews;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Workspace;

/*
 * Sprint 26B (ADR-0064): asking for leave, the manager deciding (through
 * Approvals), clashes, cover and hand-over, the calendar, and "leave" on WhatsApp.
 */
final class LeaveFakeWhatsApp implements WhatsAppActions
{
    /** @var list<array{to: string, body: string}> */
    public array $replies = [];

    public function available(?string $companyId): bool
    {
        return true;
    }

    public function send(?string $companyId, string $toPhone, string $body, array $buttons, array $templateParameters, ?string $template = null): bool
    {
        return true;
    }

    public function message(?string $companyId, string $toPhone, string $body, string $template, array $templateParameters): bool
    {
        return true;
    }

    public function reply(?string $companyId, string $toPhone, string $body): bool
    {
        $this->replies[] = ['to' => $toPhone, 'body' => $body];

        return true;
    }
}

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    Storage::fake('local');
    Carbon::setTestNow('2027-01-04 09:00:00');
    $this->ws = Workspace::create('Gatsheni Holdings', ['Ekasi iT Solutions', 'Julocode']);
    $this->origin = 'http://'.$this->ws->host();
    $this->ekasi = $this->ws->companyId('Ekasi iT Solutions');
    $this->hr = $this->ws->addMember('hr', 'Ekasi iT Solutions');
    $this->manager = $this->ws->addMember('supervisor', 'Ekasi iT Solutions');
    $this->thabo = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->nomsa = $this->ws->addMember('staff', 'Ekasi iT Solutions');
    $this->dev = $this->ws->addMember('staff', 'Julocode');
    actAs($this->ws, $this->hr);
    $this->thaboRecord = leaveRecord($this, $this->thabo->id, 'Thabo Khumalo', '2025-03-01', $this->manager->id);
    $this->nomsaRecord = leaveRecord($this, $this->nomsa->id, 'Nomsa Mahlangu', '2024-07-01', $this->manager->id);
    $this->ws->within(fn () => DB::table('staff_records')->where('id', $this->thaboRecord)->update(['work_phone' => '+27825550101']));
    $this->types = collect(api('GET', "leave/settings?company_id={$this->ekasi}")->json('data.types'))->keyBy('kind');
});

afterEach(fn () => Carbon::setTestNow());

function askLeave(array $body): TestResponse
{
    return api('POST', 'leave/requests', $body);
}

it('asks the manager, who approves in Approvals; it goes on the calendar and hands work to the cover', function (): void {
    actAs($this->ws, $this->manager);
    $job = api('POST', 'jobs', ['company_id' => $this->ekasi, 'title' => 'Server move', 'owner_id' => $this->thabo->id])->assertCreated()->json('data.id');
    api('POST', "jobs/{$job}/tasks", ['title' => 'Move the rack', 'owner_id' => $this->thabo->id, 'due_at' => '2027-01-12T15:00:00Z'])->assertCreated();

    actAs($this->ws, $this->thabo);
    $r = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-15', 'cover_user_id' => $this->nomsa->id, 'hand_over' => true])->assertCreated()->json('data');
    expect($r)->toMatchArray(['status' => 'pending', 'days' => 5, 'hand_over' => true])->and($r['cover']['name'])->not->toBeNull();
    expect(collect(api('GET', 'leave/me')->json('data.balances'))->firstWhere('kind', 'annual')['booked'])->toEqual(5);

    actAs($this->ws, $this->manager);
    $approval = api('GET', "approvals/{$r['approval_id']}")->assertOk()->json('data');
    expect($approval['title'])->toBe('Leave: Thabo Khumalo, Mon 11 Jan – Fri 15 Jan (5 days, annual leave)')
        ->and($approval['details'])->toContain('Nobody else in the team is away then.')->toContain('their tasks move over');
    api('POST', "approvals/{$r['approval_id']}/decide", ['decision' => 'approve'])->assertOk();

    actAs($this->ws, $this->thabo);
    $mine = collect(api('GET', "leave/requests?company_id={$this->ekasi}")->json('data.requests'))->first();
    expect($mine['status'])->toBe('approved');
    Notification::assertSentTo($this->thabo, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'approved');
    Notification::assertSentTo($this->nomsa, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'covering');
    $away = $this->ws->within(fn () => DB::table('calendar_events')->where('kind', 'away')->first());
    expect($away->organiser_id)->toBe($this->thabo->id)->and((bool) $away->all_day)->toBeTrue()->and($away->title)->toBe('On leave');
    // Leave is changed on the Leave page, not by dragging it on the calendar.
    api('DELETE', "calendar/events/{$away->id}")->assertStatus(409)->assertJsonPath('title', 'This is leave');
    expect($this->ws->within(fn () => DB::table('work_job_tasks')->where('title', 'Move the rack')->value('owner_id')))->toBe($this->nomsa->id);

    // Back on Monday 18th; the assign list can say so.
    actAs($this->ws, $this->manager);
    expect(api('GET', "leave/away?company_id={$this->ekasi}&from=2027-01-12&to=2027-01-12")->json("data.{$this->thabo->id}"))->toBe(['until' => '2027-01-15', 'back' => '2027-01-18']);
    $month = api('GET', "leave/month?company_id={$this->ekasi}&month=2027-03")->assertOk()->json('data');
    expect(collect($month['days_off'])->pluck('name')->all())->toContain('Human Rights Day (observed)', 'Good Friday', 'Family Day');
});

it('refuses leave that can’t work, and says why', function (): void {
    actAs($this->ws, $this->thabo);
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-09', 'to' => '2027-01-10'])->assertStatus(422)
        ->assertJsonPath('errors.from.0', 'Those dates are all days off already (weekends, public holidays or company days off).');
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-03-12'])->assertStatus(422)
        ->assertJsonPath('errors.to.0', fn (string $m): bool => str_contains($m, 'more annual leave than you have'));
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-12'])->assertCreated();
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-12', 'to' => '2027-01-13'])->assertStatus(422)
        ->assertJsonPath('errors.from.0', 'You already have leave from 11 Jan to 12 Jan. Change or cancel that first.');
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-01', 'cover_user_id' => $this->dev->id])->assertStatus(422);
});

it('warns about clashes and the limit before anyone decides', function (): void {
    actAs($this->ws, $this->hr);
    api('PUT', 'leave/settings/max-away', ['company_id' => $this->ekasi, 'max_away' => 1])->assertOk()->assertJsonPath('data.max_away', 1);
    actAs($this->ws, $this->nomsa);
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-12', 'to' => '2027-01-13'])->assertCreated();
    actAs($this->ws, $this->thabo);
    $r = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-15'])->json('data');

    actAs($this->ws, $this->manager);
    expect(api('GET', "approvals/{$r['approval_id']}")->json('data.details'))->toContain('Also away: Nomsa Mahlangu (Tue 12 Jan – Wed 13 Jan).')
        ->toContain('That’s more than the 1 people allowed away at once.');
    $team = collect(api('GET', "leave/requests?company_id={$this->ekasi}&scope=team")->json('data.requests'))->firstWhere('person', 'Thabo Khumalo');
    expect($team['clashes']['over_limit'])->toBeTrue();
});

it('cancels waiting leave (withdrawing the approval) and future approved leave (off the calendar)', function (): void {
    actAs($this->ws, $this->thabo);
    $r = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-11'])->json('data');
    api('POST', "leave/requests/{$r['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect($this->ws->within(fn () => DB::table('approval_requests')->where('id', $r['approval_id'])->value('status')))->toBe('cancelled');

    $r2 = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-20', 'to' => '2027-01-20'])->json('data');
    actAs($this->ws, $this->manager);
    api('POST', "approvals/{$r2['approval_id']}/decide", ['decision' => 'approve'])->assertOk();
    actAs($this->ws, $this->thabo);
    api('POST', "leave/requests/{$r2['id']}/cancel")->assertOk();
    expect($this->ws->within(fn () => DB::table('calendar_events')->where('kind', 'away')->value('status')))->toBe('cancelled');
    Notification::assertSentTo($this->manager, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'cancelled');

    // Declined leave: the person hears.
    $r3 = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-25', 'to' => '2027-01-25'])->json('data');
    actAs($this->ws, $this->manager);
    api('POST', "approvals/{$r3['approval_id']}/decide", ['decision' => 'reject', 'comment' => 'Month-end that week'])->assertOk();
    Notification::assertSentTo($this->thabo, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'declined');
});

it('lets HR record leave for someone, approved at once, with a sick note kept privately', function (): void {
    $r = askLeave(['staff_record_id' => $this->thaboRecord, 'type_id' => $this->types['sick']['id'], 'from' => '2027-01-04', 'to' => '2027-01-06'])->assertCreated()->json('data');
    expect($r)->toMatchArray(['status' => 'approved', 'days' => 3, 'note_needed' => true]);

    actAs($this->ws, $this->thabo);
    api('POST', "leave/requests/{$r['id']}/note", ['note' => UploadedFile::fake()->create('note.exe', 10, 'application/octet-stream')])->assertStatus(422);
    $this->post("http://{$this->ws->host()}/api/v1/leave/requests/{$r['id']}/note", ['note' => UploadedFile::fake()->image('sick-note.jpg')], ['Origin' => $this->origin, 'Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.has_note', true)->assertJsonPath('data.note_needed', false);
    expect(api('GET', "leave/requests/{$r['id']}/note-link")->assertOk()->json('data.url'))->toContain('signature=');

    actAs($this->ws, $this->nomsa);
    api('GET', "leave/requests/{$r['id']}/note-link")->assertNotFound();
    api('POST', "leave/requests/{$r['id']}/cancel")->assertNotFound();
});

it('answers “leave” on WhatsApp from a staff member’s work number', function (): void {
    $wa = new LeaveFakeWhatsApp;
    app()->instance(WhatsAppActions::class, $wa);
    app()->instance(ClientMessages::class, new class implements ClientMessages
    {
        public function tellJobClient(string $jobId, string $text): string
        {
            return 'sent';
        }

        public function jobMessage(string $jobId, string $messageId): ?array
        {
            return null;
        }

        public function inboundWhatsApp(string $messageId): ?array
        {
            return $messageId === '01900000-0000-7000-8000-00000000000a' ? ['phone' => '27825550101', 'body' => 'Leave?'] : ['phone' => '27820000000', 'body' => 'leave'];
        }
    });
    MessageReceived::dispatch($this->ws->group->id, $this->ekasi, '01900000-0000-7000-8000-000000000001', '01900000-0000-7000-8000-00000000000a', false, null, null, 'WhatsApp', 'whatsapp');
    MessageReceived::dispatch($this->ws->group->id, $this->ekasi, '01900000-0000-7000-8000-000000000001', '01900000-0000-7000-8000-00000000000b', false, null, null, 'WhatsApp', 'whatsapp');
    expect($wa->replies)->toHaveCount(1)->and($wa->replies[0]['body'])->toStartWith('Hi Thabo. Your leave:')->toContain('Annual leave:')->toContain('/leave');
});

it('keeps leave requests inside their company and workspace', function (): void {
    actAs($this->ws, $this->thabo);
    $r = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-01-11', 'to' => '2027-01-11'])->json('data');

    actAs($this->ws, $this->dev);
    api('GET', "leave/requests?company_id={$this->ekasi}&scope=team")->assertForbidden();
    api('POST', "leave/requests/{$r['id']}/cancel")->assertNotFound();
    askLeave(['staff_record_id' => $this->thaboRecord, 'type_id' => $this->types['annual']['id'], 'from' => '2027-01-20', 'to' => '2027-01-20'])->assertNotFound();

    $other = Workspace::create('Other Group', ['Other Co']);
    actAs($other, $other->owner);
    $this->ws = $other;
    $this->origin = 'http://'.$other->host();
    api('POST', "leave/requests/{$r['id']}/cancel")->assertNotFound();
    api('GET', "leave/month?company_id={$this->ekasi}&month=2027-01")->assertForbidden();
});

it('books leave once when it’s sent twice, holding the person’s leave still while it checks', function (): void {
    actAs($this->ws, $this->thabo);
    $locks = 0;
    DB::listen(function (QueryExecuted $q) use (&$locks): void {
        $locks += str_contains($q->sql, 'pg_advisory_xact_lock') && in_array('leave:'.$this->thaboRecord, $q->bindings, true) ? 1 : 0;
    });
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-03'])->assertCreated();
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-03'])->assertUnprocessable()
        ->assertJsonPath('errors.from.0', 'You already have leave from 1 Feb to 3 Feb. Change or cancel that first.');
    expect($locks)->toBe(2)
        ->and($this->ws->within(fn () => DB::table('leave_requests')->where('staff_record_id', $this->thaboRecord)->count()))->toBe(1);
});

it('never leaves leave waiting with nobody to approve it when asking for approval fails', function (): void {
    actAs($this->ws, $this->thabo);
    $this->mock(ApprovalRequests::class, fn ($m) => $m->shouldReceive('askFor')->andThrow(new RuntimeException('Approvals is down')));
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-03'])->assertServerError();
    expect($this->ws->within(fn () => DB::table('leave_requests')->where('staff_record_id', $this->thaboRecord)->count()))->toBe(0);
});

it('works the balance out again when approving, and says so plainly when it goes below nil', function (): void {
    actAs($this->ws, $this->thabo);
    $available = (float) collect(api('GET', 'leave/me')->json('data.balances'))->firstWhere('kind', 'annual')['available'];
    $r = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-05'])->assertCreated()->json('data');
    // Meanwhile HR records other leave that uses up all but 2 days (a little more builds up by February).
    actAs($this->ws, $this->hr);
    $other = $available - 2;
    api('POST', "leave/people/{$this->thaboRecord}/adjustments", ['type_id' => $this->types['annual']['id'], 'days' => -$other, 'reason' => 'Leave taken before we used the app'])->assertSuccessful();

    actAs($this->ws, $this->manager);
    api('POST', "approvals/{$r['approval_id']}/decide", ['decision' => 'approve'])->assertOk();
    Notification::assertSentTo($this->thabo, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'approved' && str_contains((string) $n->comment, 'more annual leave than is left, because other leave was approved first'));
    Notification::assertSentTo($this->manager, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'short');
    expect($this->ws->within(fn () => DB::table('leave_requests')->where('id', $r['id'])->value('status')))->toBe('approved');
});

it('changes the last day of approved leave: shorter gives days back, longer asks again for the extra days', function (): void {
    actAs($this->ws, $this->thabo);
    $r = askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-05'])->assertCreated()->json('data');
    api('POST', "leave/requests/{$r['id']}/last-day", ['to' => '2027-02-03'])->assertStatus(409); // still waiting
    actAs($this->ws, $this->manager);
    api('POST', "approvals/{$r['approval_id']}/decide", ['decision' => 'approve'])->assertOk();

    actAs($this->ws, $this->thabo);
    $before = (float) collect(api('GET', 'leave/me')->json('data.balances'))->firstWhere('kind', 'annual')['available'];
    api('POST', "leave/requests/{$r['id']}/last-day", ['to' => '2027-01-29'])->assertUnprocessable()->assertJsonValidationErrors(['to']);
    $short = api('POST', "leave/requests/{$r['id']}/last-day", ['to' => '2027-02-03'])->assertOk()->json('data');
    expect($short)->toMatchArray(['to' => '2027-02-03', 'days' => 3, 'status' => 'approved']);
    expect((float) collect(api('GET', 'leave/me')->json('data.balances'))->firstWhere('kind', 'annual')['available'])->toEqual($before + 2);
    Notification::assertSentTo($this->manager, LeaveNews::class, fn (LeaveNews $n): bool => $n->kind === 'changed');

    // Longer: the two extra days wait for approval; the approved part stays as it is.
    $extra = api('POST', "leave/requests/{$r['id']}/last-day", ['to' => '2027-02-05'])->assertOk()->json('data');
    expect($extra)->toMatchArray(['from' => '2027-02-04', 'to' => '2027-02-05', 'days' => 2, 'status' => 'pending'])->and($extra['approval_id'])->not->toBeNull();
    expect($this->ws->within(fn () => DB::table('leave_requests')->where('id', $r['id'])->value('ends_on')))->toStartWith('2027-02-03');

    // Someone else can't change Thabo's leave.
    actAs($this->ws, $this->nomsa);
    api('POST', "leave/requests/{$r['id']}/last-day", ['to' => '2027-02-02'])->assertNotFound();
});

it('tells workflows about leave once it is saved, and never about a refused request', function (): void {
    Event::fake([LeaveRequested::class]);
    actAs($this->ws, $this->thabo);
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-01', 'to' => '2027-02-03'])->assertCreated();
    askLeave(['type_id' => $this->types['annual']['id'], 'from' => '2027-02-02', 'to' => '2027-02-04'])->assertUnprocessable(); // overlaps
    Event::assertDispatchedTimes(LeaveRequested::class, 1);
});
