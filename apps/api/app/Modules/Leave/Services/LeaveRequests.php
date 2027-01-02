<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Approvals\Contracts\ApprovalCover;
use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Calendar\Contracts\AwayTime;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Leave\Events\LeaveRequested;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Notifications\LeaveNews;
use App\Modules\Leave\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Contracts\StaffRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Modules\ModuleSwitches;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Asking for leave and deciding it (Sprint 26B, ADR-0064). The person's
 * manager approves first (one tap on WhatsApp, push or email, through
 * Approvals); clashes with the team are shown before anyone decides; approved
 * leave goes on the calendar and, if asked, hands work to whoever covers.
 */
final readonly class LeaveRequests
{
    public const NOTE_TYPES = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'pdf'];

    public function __construct(
        private Calendar $calendar,
        private Balances $balances,
        private Policies $policies,
        private StaffDirectory $staff,
        private ApprovalRequests $approvals,
        private AwayTime $away,
        private ModuleSwitches $switches,
        private Ledger $ledger,
        private Jobs $jobs,
        private People $people,
        private Access $access,
        private Organisations $organisations,
        private AuditTrail $audit,
        private AuthFactory $auth,
        private TenantContextManager $tenancy,
        private FilesystemManager $files,
        private Container $container,
        private ApprovalCover $approvalCover,
    ) {}

    /**
     * Asks for leave (or, for HR, records it for someone, approved at once).
     *
     * @param  array{staff_record_id?: string|null, type_id: string, from: string, to: string, start_half?: bool, end_half?: bool, reason?: string|null, cover_user_id?: string|null, hand_over?: bool}  $d
     * @return array<string, mixed>
     */
    public function ask(array $d, ?UploadedFile $note = null): array
    {
        $me = $this->userId();
        $recordId = $d['staff_record_id'] ?? null;
        $s = $recordId !== null ? ($this->staff->find($recordId) ?? throw $this->notFound())
            : ($this->staff->forUser($me) ?? throw new ProblemException(404, 'no_record', 'No staff record', 'You don’t have a staff record yet. Ask HR or the owner to add you.'));
        $forSelf = $s->userId === $me;
        $manage = $this->canManage($s->companyId);
        if (! $forSelf && ! $manage) {
            throw $this->notFound();
        }
        $this->policies->ensure($s->companyId);
        $t = LeaveType::query()->where('company_id', $s->companyId)->where('active', true)->find($d['type_id']) ?? throw $this->invalid('type_id', 'Choose a kind of leave.');
        $from = $this->date($d['from'], 'from');
        $to = $this->date($d['to'], 'to');
        if ($to->lt($from)) {
            throw $this->invalid('to', 'The last day can’t be before the first.');
        }
        if ($from->lt(SaDate::today()->subDays(30)) && ! $manage) {
            throw $this->invalid('from', 'For leave more than a month ago, ask HR to record it.');
        }
        $count = $this->calendar->count($s->companyId, $this->calendar->workDays($s->companyId, $s->id), $t->counts, $from, $to, (bool) ($d['start_half'] ?? false), (bool) ($d['end_half'] ?? false));
        if ($count['days'] <= 0) {
            throw $this->invalid('from', 'Those dates are all days off already (weekends, public holidays or company days off).');
        }
        $cover = $d['cover_user_id'] ?? null;
        if ($cover !== null && ($cover === $s->userId || ! $this->people->isAssignable($cover, $s->companyId))) {
            throw $this->invalid('cover_user_id', 'Choose someone in the company to cover.');
        }
        $recordNow = $manage && ! $forSelf;
        // One request at a time per person: a double tap or two phones can't book the same days twice,
        // and the balance is checked with nothing else changing it. The approval is asked for in the
        // same transaction, so leave is never left waiting with nobody to approve it.
        $r = DB::transaction(function () use ($s, $t, $from, $to, $d, $count, $cover, $recordNow, $me, $note, $manage): LeaveRequest {
            self::lockPerson($s->id);
            $balance = $this->balances->forType($s, $t, $from);
            if (($balance['tracked'] ?? false) === true) {
                $after = (float) $balance['available'] - (float) ($balance['booked'] ?? 0) - $count['days'];
                if ($after < 0 && ! $manage) {
                    throw $this->invalid('to', 'That’s '.LeaveDesk::days(-$after).' more '.mb_strtolower($t->name).' than you have. Choose fewer days, or ask for unpaid leave for the rest.');
                }
            }
            $overlap = LeaveRequest::query()->where('staff_record_id', $s->id)->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])
                ->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->first();
            if ($overlap instanceof LeaveRequest) {
                throw $this->invalid('from', 'You already have leave from '.$overlap->starts_on->format('j M').' to '.$overlap->ends_on->format('j M').'. Change or cancel that first.');
            }
            $r = LeaveRequest::query()->create(['company_id' => $s->companyId, 'staff_record_id' => $s->id, 'user_id' => $s->userId, 'leave_type_id' => $t->id,
                'starts_on' => $from, 'ends_on' => $to, 'start_half' => (bool) ($d['start_half'] ?? false), 'end_half' => (bool) ($d['end_half'] ?? false),
                'days' => $count['days'], 'status' => $recordNow ? LeaveRequest::APPROVED : LeaveRequest::PENDING,
                'reason' => isset($d['reason']) && trim((string) $d['reason']) !== '' ? mb_substr(trim((string) $d['reason']), 0, 500) : null,
                'cover_user_id' => $cover, 'hand_over' => $cover !== null && (bool) ($d['hand_over'] ?? false), 'created_by' => $me,
                'decided_by' => $recordNow ? $me : null, 'decided_at' => $recordNow ? Carbon::now() : null]);
            if ($note !== null) {
                $this->storeNote($r, $note);
            }
            $this->audit->record($recordNow ? 'leave.request.recorded' : 'leave.request.asked', 'leave_request', $r->id, $s->companyId,
                ['after' => ['type' => $t->name, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'days' => $count['days']]]);
            // R4: workflows hear about it once it's saved (never for a refused request).
            $group = (string) $this->tenancy->current()?->groupId;
            DB::afterCommit(fn () => LeaveRequested::dispatch($group, $s->companyId, $r->id, (float) $count['days'], $t->name, $s->name, $recordNow));
            if (! $recordNow) {
                $this->askApproval($r, $s, $t, $balance, $count['days'], $cover, $me);
            }

            return $r;
        });
        if ($recordNow) {
            $this->approved($r, $s, $t);
        }

        return $this->present($r->refresh());
    }

    /**
     * Cancels leave: waiting leave is withdrawn; approved leave that hasn't started comes off the calendar.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $id): array
    {
        $r = LeaveRequest::query()->find($id) ?? throw $this->notFound();
        $s = $this->staff->find($r->staff_record_id) ?? throw $this->notFound();
        $me = $this->userId();
        if ($s->userId !== $me && ! $this->canManage($s->companyId)) {
            throw $this->notFound();
        }
        if (! in_array($r->status, [LeaveRequest::PENDING, LeaveRequest::APPROVED], true)) {
            throw new ProblemException(409, 'conflict', 'Already '.$r->status, 'This leave is already '.$r->status.'.');
        }
        if ($r->status === LeaveRequest::APPROVED && $r->starts_on->lt(SaDate::today()) && ! $this->canManage($s->companyId)) {
            throw new ProblemException(409, 'conflict', 'Already started', 'This leave has started. Ask HR to change it.');
        }
        $wasApproved = $r->status === LeaveRequest::APPROVED;
        $r->forceFill(['status' => LeaveRequest::CANCELLED, 'decided_at' => Carbon::now(), 'decided_by' => $me])->save();
        if ($r->approval_request_id !== null && ! $wasApproved) {
            $this->approvals->withdraw($r->approval_request_id);
        }
        if ($r->calendar_event_id !== null) {
            $this->away->clearAway($r->calendar_event_id);
        }
        $this->audit->record('leave.request.cancelled', 'leave_request', $r->id, $r->company_id, ['after' => ['was' => $wasApproved ? 'approved' : 'waiting']]);
        if ($wasApproved && $s->managerId !== null && $s->managerId !== $me) {
            $t = LeaveType::query()->find($r->leave_type_id);
            $this->people->notify([$s->managerId], (new LeaveNews('cancelled', $this->what($r, $t), $this->url($r->company_id, '/leave'), null, $s->name))
                ->withBrand($this->organisations->mailBrand($r->company_id)));
        }

        return $this->present($r);
    }

    /**
     * Changes the last day of approved leave ("I came back early", or "I need
     * two more days"). Shorter: the unused days go back at once. Longer: the
     * extra days are asked for like any leave, so they're approved again.
     *
     * @return array<string, mixed> the leave (shorter), or the new request for the extra days (longer)
     */
    public function changeLastDay(string $id, string $to, bool $endHalf): array
    {
        $r = LeaveRequest::query()->find($id) ?? throw $this->notFound();
        $s = $this->staff->find($r->staff_record_id) ?? throw $this->notFound();
        $me = $this->userId();
        $manage = $this->canManage($s->companyId);
        if ($s->userId !== $me && ! $manage) {
            throw $this->notFound();
        }
        if ($r->status !== LeaveRequest::APPROVED) {
            throw new ProblemException(409, 'conflict', 'Not approved leave', 'Only approved leave can be changed like this. Cancel leave that’s still waiting and ask again.');
        }
        if ($r->ends_on->lt(SaDate::today()) && ! $manage) {
            throw new ProblemException(409, 'conflict', 'Already over', 'This leave is over. Ask HR to change it.');
        }
        $new = $this->date($to, 'to');
        if ($new->lt($r->starts_on)) {
            throw $this->invalid('to', 'The last day can’t be before the first day ('.$r->starts_on->format('j M').').');
        }
        $t = LeaveType::query()->find($r->leave_type_id) ?? throw $this->notFound();
        if ($new->gt($r->ends_on)) {
            return $this->ask(['staff_record_id' => $s->id, 'type_id' => $t->id, 'from' => $r->ends_on->copy()->addDay()->toDateString(), 'to' => $new->toDateString(),
                'end_half' => $endHalf, 'reason' => 'More days straight after leave that ended '.$r->ends_on->format('j M Y').'.', 'cover_user_id' => $r->cover_user_id, 'hand_over' => $r->hand_over]);
        }
        $count = $this->calendar->count($s->companyId, $this->calendar->workDays($s->companyId, $s->id), $t->counts, $r->starts_on, $new, $r->start_half, $endHalf);
        if ($count['days'] <= 0) {
            throw $this->invalid('to', 'That leaves no days of leave. Cancel it instead.');
        }
        $before = ['to' => $r->ends_on->toDateString(), 'days' => $r->days];
        DB::transaction(function () use (&$r, $new, $endHalf, $count, $before): void {
            self::lockPerson($r->staff_record_id);
            $r = LeaveRequest::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($r->status !== LeaveRequest::APPROVED || $r->ends_on->toDateString() !== $before['to']) {
                throw new ProblemException(409, 'conflict', 'Changed already', 'This leave was just changed. Refresh and try again.');
            }
            $r->forceFill(['ends_on' => $new, 'end_half' => $endHalf, 'days' => $count['days']])->save();
            $this->audit->record('leave.request.last_day_changed', 'leave_request', $r->id, $r->company_id, ['before' => $before, 'after' => ['to' => $new->toDateString(), 'days' => $count['days']]]);
        });
        if ($r->calendar_event_id !== null && $s->userId !== null) {
            $this->away->clearAway($r->calendar_event_id);
            $r->forceFill(['calendar_event_id' => $this->away->markAway($s->companyId, $s->userId, 'On leave', $r->starts_on->toDateString(), $r->ends_on->toDateString())])->save();
        }
        if ($s->managerId !== null && $s->managerId !== $me) {
            $this->people->notify([$s->managerId], (new LeaveNews('changed', $this->what($r, $t), $this->url($r->company_id, '/leave'), null, $s->name))
                ->withBrand($this->organisations->mailBrand($r->company_id)));
        }

        return $this->present($r);
    }

    /** The answer from Approvals. */
    public function decided(ApprovalDecided $e): void
    {
        if ($e->sourceModule !== 'leave' || $e->sourceId === null || $e->status === 'cancelled') {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e): void {
            $r = LeaveRequest::query()->find($e->sourceId);
            if (! $r instanceof LeaveRequest || $r->approval_request_id !== $e->requestId || $r->status !== LeaveRequest::PENDING) {
                return;
            }
            $s = $this->staff->find($r->staff_record_id);
            $t = LeaveType::query()->find($r->leave_type_id);
            if ($s === null || ! $t instanceof LeaveType) {
                return;
            }
            if ($e->status === 'approved') {
                // Work the balance out again now: other leave may have been approved since this was asked for.
                $short = DB::transaction(function () use (&$r, $s, $t): ?float {
                    self::lockPerson($s->id);
                    $r = LeaveRequest::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();
                    if ($r->status !== LeaveRequest::PENDING) {
                        return null;
                    }
                    $balance = $this->balances->forType($s, $t, $r->starts_on);
                    $short = ($balance['tracked'] ?? false) === true ? round($r->days - (float) $balance['available'], 2) : 0.0;
                    $r->forceFill(['status' => LeaveRequest::APPROVED, 'decided_at' => Carbon::now()])->save();
                    $this->audit->record('leave.request.approved', 'leave_request', $r->id, $r->company_id, $short > 0 ? ['after' => ['short_by_days' => $short]] : []);

                    return max(0.0, $short);
                });
                if ($short === null) {
                    return;
                }
                $this->approved($r, $s, $t, $short > 0 ? 'This is '.LeaveDesk::days($short).' more '.mb_strtolower($t->name).' than is left, because other leave was approved first. HR will sort out the difference.' : null);
                if ($short > 0 && $s->managerId !== null) {
                    $this->people->notify([$s->managerId], (new LeaveNews('short', $this->what($r, $t), $this->url($r->company_id, '/leave'), null, $s->name))
                        ->withBrand($this->organisations->mailBrand($r->company_id)));
                }
            } else {
                $r->forceFill(['status' => LeaveRequest::DECLINED, 'decided_at' => Carbon::now()])->save();
                $this->audit->record('leave.request.declined', 'leave_request', $r->id, $r->company_id);
                if ($s->userId !== null) {
                    $this->people->notify([$s->userId], (new LeaveNews('declined', $this->what($r, $t), $this->url($r->company_id, '/leave')))->withBrand($this->organisations->mailBrand($r->company_id)));
                }
            }
        });
    }

    /**
     * Requests: mine, my team's (managers), or everyone's (people who manage leave); waiting first.
     *
     * @return array<string, mixed>
     */
    public function list(string $companyId, string $scope): array
    {
        $me = $this->userId();
        $manage = $this->canManage($companyId);
        $people = $this->visiblePeople($companyId);
        $ids = array_map(fn (StaffRef $s): string => $s->id, $scope === 'mine' ? array_values(array_filter($people, fn (StaffRef $s): bool => $s->userId === $me)) : array_values(array_filter($people, fn (StaffRef $s): bool => $s->userId !== $me)));
        $rows = $ids === [] ? [] : LeaveRequest::query()->whereIn('staff_record_id', $ids)
            ->where(fn ($w) => $w->where('status', LeaveRequest::PENDING)->orWhere('ends_on', '>=', SaDate::today()->subDays(60)->toDateString()))
            ->orderByRaw("status = 'pending' desc")->orderBy('starts_on')->limit(300)->get()->all();

        // Load people, types and names once for the whole list (Sprint 26D).
        $staff = [];
        foreach ($people as $p) {
            $staff[$p->id] = $p;
        }
        $loaded = ['staff' => $staff, 'types' => LeaveType::query()->where('company_id', $companyId)->get()->keyBy('id')->all(),
            'names' => $this->people->names($this->peopleOn($rows))];

        return ['can_manage' => $manage, 'requests' => array_map(fn (LeaveRequest $r): array => $this->present($r, true, $loaded), array_values($rows))];
    }

    /**
     * Who's away in a month: the team, their leave (approved and waiting), public holidays and company days off.
     *
     * @return array<string, mixed>
     */
    public function month(string $companyId, string $month): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month.'-01') ?: throw $this->invalid('month', 'Choose a month.');
        $start = $start->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $people = $this->visiblePeople($companyId, $this->switches->settings('leave', $companyId)['whos_away'] === 'everyone');
        $me = $this->userId();
        $manage = $this->canManage($companyId);
        $close = [];
        foreach ($people as $p) {
            if ($manage || $p->userId === $me || $p->managerId === $me) {
                $close[$p->id] = true;
            }
        }
        $byId = [];
        foreach ($people as $p) {
            $byId[$p->id] = $p;
        }
        $types = LeaveType::query()->where('company_id', $companyId)->get()->keyBy('id');
        $entries = $byId === [] ? [] : LeaveRequest::query()->whereIn('staff_record_id', array_keys($byId))->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])
            ->where('starts_on', '<=', $end->toDateString())->where('ends_on', '>=', $start->toDateString())->orderBy('starts_on')->get()
            ->map(fn (LeaveRequest $r): array => ['id' => $r->id, 'staff_record_id' => $r->staff_record_id, 'from' => $r->starts_on->toDateString(), 'to' => $r->ends_on->toDateString(),
                // Colleagues see that someone is away, not which kind of leave (sick leave stays private).
                'status' => $r->status, 'type' => isset($close[$r->staff_record_id]) ? ($types[$r->leave_type_id]->name ?? 'Leave') : 'Away',
                'color' => isset($close[$r->staff_record_id]) ? ($types[$r->leave_type_id]->color ?? '#64748b') : '#64748b'])->all();
        $off = array_filter($this->calendar->daysOff($companyId, $start, $end), fn (string $k): bool => $k >= $start->toDateString() && $k <= $end->toDateString(), ARRAY_FILTER_USE_KEY);
        ksort($off);
        $daysOff = [];
        foreach ($off as $d => $why) {
            $daysOff[] = ['date' => $d, 'name' => (string) preg_replace('/^(Public holiday|Company day off): /', '', $why)];
        }

        return ['month' => $start->format('Y-m'), 'work_days' => $this->calendar->workDays($companyId, null),
            'people' => array_values(array_map(fn (StaffRef $p): array => ['id' => $p->id, 'name' => $p->name, 'is_me' => $p->userId === $this->userId()], $people)),
            'entries' => array_values($entries), 'days_off' => $daysOff];
    }

    /**
     * People away (approved leave) in a company between two dates, for the assign lists: user id => back on.
     *
     * @return array<string, array{until: string, back: string}>
     */
    public function away(string $companyId, string $from, string $to): array
    {
        $f = $this->date($from, 'from');
        $t = $this->date($to, 'to');
        $rows = LeaveRequest::query()->where('company_id', $companyId)->where('status', LeaveRequest::APPROVED)->whereNotNull('user_id')
            ->where('starts_on', '<=', $t->toDateString())->where('ends_on', '>=', $f->toDateString())->get();
        if ($rows->isEmpty()) {
            return [];
        }
        // Days off and working weeks loaded once for everyone (Sprint 26D).
        $last = Carbon::parse((string) $rows->max(fn (LeaveRequest $r): string => $r->ends_on->toDateString()));
        $off = $this->calendar->daysOff($companyId, $f->copy(), $last->copy()->addDays(21));
        $out = [];
        $this->ledger->with($companyId, array_values(array_unique($rows->pluck('staff_record_id')->all())), function () use ($rows, $off, &$out): void {
            foreach ($rows as $r) {
                $back = $r->ends_on->copy()->addDay();
                $workDays = $this->calendar->workDays($r->company_id, $r->staff_record_id);
                for ($i = 0; $i < 21 && (! in_array($back->isoWeekday(), $workDays, true) || isset($off[$back->toDateString()])); $i++) {
                    $back->addDay();
                }
                $prev = $out[(string) $r->user_id]['until'] ?? null;
                if ($prev === null || $r->ends_on->toDateString() > $prev) {
                    $out[(string) $r->user_id] = ['until' => $r->ends_on->toDateString(), 'back' => $back->toDateString()];
                }
            }
        });

        return $out;
    }

    /** A short-lived link to a note on leave (for the person, their manager and HR). */
    public function noteLink(string $id): string
    {
        $r = LeaveRequest::query()->find($id) ?? throw $this->notFound();
        $s = $this->staff->find($r->staff_record_id) ?? throw $this->notFound();
        if ($r->note_path === null || ! ($s->userId === $this->userId() || $s->managerId === $this->userId() || $this->canManage($s->companyId))) {
            throw $this->notFound();
        }

        return URL::temporarySignedRoute('api.v1.leave.note', now()->addMinutes(5), ['leave' => $r->id]);
    }

    /** @return array{path: string, name: string}|null for the signed download (the signature is the permission) */
    public function noteFile(string $groupId, string $id): ?array
    {
        return $this->tenancy->run(new TenantContext($groupId, $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds())),
            function () use ($id): ?array {
                $r = LeaveRequest::query()->find($id);

                return $r instanceof LeaveRequest && $r->note_path !== null ? ['path' => $r->note_path, 'name' => (string) $r->note_name] : null;
            });
    }

    public function disk(): Filesystem
    {
        return $this->files->disk((string) config('uwh.work.attachments_disk', 'local'));
    }

    /**
     * Adds a note (e.g. a sick note photo) to someone's own leave.
     *
     * @return array<string, mixed>
     */
    public function addNote(string $id, UploadedFile $note): array
    {
        $r = LeaveRequest::query()->find($id) ?? throw $this->notFound();
        $s = $this->staff->find($r->staff_record_id) ?? throw $this->notFound();
        if ($s->userId !== $this->userId() && ! $this->canManage($s->companyId)) {
            throw $this->notFound();
        }
        $this->storeNote($r, $note);
        $this->audit->record('leave.request.note_added', 'leave_request', $r->id, $r->company_id);

        return $this->present($r->refresh());
    }

    /** "leave" on WhatsApp from a staff member's work number: their balances and a link (Sprint 26B). */
    public function fromWhatsApp(MessageReceived $e): void
    {
        if ($e->channel !== 'whatsapp' || $e->companyId === null) {
            return;
        }
        $companies = $this->tenancy->run(new TenantContext($e->groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($e->groupId, $companies), function () use ($e): void {
            $msg = $this->container->make(ClientMessages::class)->inboundWhatsApp($e->messageId);
            if ($msg === null || preg_match('/^\s*(my\s+)?(leave|balance)\s*\??\s*$/i', $msg['body']) !== 1) {
                return;
            }
            $s = $this->staff->forPhone($msg['phone'], $e->companyId);
            if ($s === null || ! $this->switches->isOn('leave', $s->companyId)) {
                return;
            }
            $lines = [];
            foreach ($this->balances->all($s) as $b) {
                if (($b['tracked'] ?? false) === true) {
                    $lines[] = $b['name'].': '.LeaveDesk::days((float) $b['available']).' left'.(($b['booked'] ?? 0) > 0 ? ' ('.LeaveDesk::days((float) $b['booked']).' waiting)' : '');
                }
            }
            $this->container->make(WhatsAppActions::class)->reply($e->companyId, $msg['phone'],
                'Hi '.explode(' ', $s->name)[0].". Your leave:\n".implode("\n", $lines)."\n\nAsk for leave in the app: ".$this->url($s->companyId, '/leave'));
        });
    }

    // --- helpers ---

    /** Holds this person's leave still until the transaction ends (asking, approving, changing). */
    private static function lockPerson(string $staffRecordId): void
    {
        DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['leave:'.$staffRecordId]);
    }

    /**
     * @param  array<string, mixed>  $balance
     */
    private function askApproval(LeaveRequest $r, StaffRef $s, LeaveType $t, array $balance, float $days, ?string $cover, string $me): void
    {
        $from = $r->starts_on;
        $to = $r->ends_on;
        $clash = $this->clashes($s, $from, $to);
        $title = 'Leave: '.$s->name.', '.$this->range($from, $to).' ('.LeaveDesk::days($days).', '.mb_strtolower($t->name).')';
        $details = array_filter([
            ($balance['tracked'] ?? false) ? LeaveDesk::days(max(0.0, (float) $balance['available'] - (float) ($balance['booked'] ?? 0) - $days)).' left after this.' : null,
            $clash['people'] !== [] ? 'Also away: '.implode('; ', array_map(fn (array $c): string => $c['name'].' ('.$this->range(Carbon::parse($c['from']), Carbon::parse($c['to'])).')', $clash['people'])).'.' : 'Nobody else in the team is away then.',
            $clash['over_limit'] ? 'That’s more than the '.$clash['limit'].' people allowed away at once.' : null,
            $cover !== null ? 'Covering: '.($this->people->names([$cover])[$cover] ?? 'someone').($r->hand_over ? ' (their tasks move over)' : '').'.' : null,
            $r->reason !== null ? 'Reason: '.$r->reason : null,
        ]);
        $approvalId = $this->approvals->askFor($s->companyId, 'leave', mb_substr($title, 0, 200), null, implode("\n", $details), null, $s->userId ?? $me, 'leave', $r->id,
            $s->managerId !== null && $s->managerId !== $s->userId ? [$s->managerId] : null);
        $r->forceFill(['approval_request_id' => $approvalId])->save();
    }

    private function approved(LeaveRequest $r, StaffRef $s, LeaveType $t, ?string $warning = null): void
    {
        if ($s->userId !== null) {
            $r->forceFill(['calendar_event_id' => $this->away->markAway($s->companyId, $s->userId, 'On leave', $r->starts_on->toDateString(), $r->ends_on->toDateString())])->save();
            // Someone who approves for others is offered "while I'm away, send my approvals to…" (ADR-0171), with their cover suggested.
            $from = $r->starts_on->toDateString();
            $to = $r->ends_on->toDateString();
            $coverUrl = $this->approvalCover->shouldSuggest($s->userId, $s->companyId, $from, $to)
                ? $this->url($r->company_id, '/approvals?'.http_build_query(array_filter(['cover' => 1, 'from' => $from, 'to' => $to, 'to_user' => $r->cover_user_id]))) : null;
            $this->people->notify([$s->userId], (new LeaveNews('approved', $this->what($r, $t), $this->url($r->company_id, '/leave'), $warning, null, $coverUrl))->withBrand($this->organisations->mailBrand($r->company_id)));
            if ($r->cover_user_id !== null) {
                if ($r->hand_over) {
                    $this->jobs->coverWhileAway($r->company_id, $s->userId, $r->cover_user_id, $r->starts_on->toDateString(), $r->ends_on->toDateString());
                }
                $this->people->notify([$r->cover_user_id], (new LeaveNews('covering', $this->range($r->starts_on, $r->ends_on), $this->url($r->company_id, '/my-work'), null, $s->name))
                    ->withBrand($this->organisations->mailBrand($r->company_id)));
            }
        }
    }

    /** @return array{people: list<array{name: string, from: string, to: string}>, limit: int|null, over_limit: bool} */
    public function clashes(StaffRef $s, Carbon $from, Carbon $to): array
    {
        $team = array_values(array_filter($this->staff->current($s->companyId), fn (StaffRef $p): bool => $p->id !== $s->id
            && ($s->managerId === null ? true : $p->managerId === $s->managerId || $p->userId === $s->managerId)));
        $names = [];
        foreach ($team as $p) {
            $names[$p->id] = $p->name;
        }
        $rows = $names === [] ? [] : array_values(LeaveRequest::query()->whereIn('staff_record_id', array_map('strval', array_keys($names)))->whereIn('status', [LeaveRequest::PENDING, LeaveRequest::APPROVED])
            ->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->orderBy('starts_on')->get()->all());
        $people = array_map(fn (LeaveRequest $r): array => ['name' => $names[$r->staff_record_id] ?? 'Someone', 'from' => $r->starts_on->toDateString(), 'to' => $r->ends_on->toDateString()], $rows);
        $limit = LeaveSetting::query()->where('company_id', $s->companyId)->value('max_away');
        $limit = is_numeric($limit) ? (int) $limit : null;
        $awayCount = count(array_unique(array_map(fn (LeaveRequest $r): string => $r->staff_record_id, $rows)));

        return ['people' => $people, 'limit' => $limit, 'over_limit' => $limit !== null && $awayCount + 1 > $limit];
    }

    /**
     * Cover people and deciders named on these requests.
     *
     * @param  array<int, LeaveRequest>  $rows
     * @return list<string>
     */
    private function peopleOn(array $rows): array
    {
        $ids = [];
        foreach ($rows as $r) {
            foreach ([$r->cover_user_id, $r->decided_by] as $id) {
                if ($id !== null) {
                    $ids[$id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @param  array{staff: array<string, StaffRef>, types: array<string, LeaveType>, names: array<string, string>}|null  $loaded  people, types and names already loaded for a list
     * @return array<string, mixed>
     */
    private function present(LeaveRequest $r, bool $withClashes = false, ?array $loaded = null): array
    {
        $s = $loaded !== null ? ($loaded['staff'][$r->staff_record_id] ?? null) : $this->staff->find($r->staff_record_id);
        $t = $loaded !== null ? ($loaded['types'][$r->leave_type_id] ?? null) : LeaveType::query()->find($r->leave_type_id);
        $names = $loaded['names'] ?? $this->people->names(array_values(array_filter([$r->cover_user_id, $r->decided_by])));
        $out = ['id' => $r->id, 'company_id' => $r->company_id, 'staff_record_id' => $r->staff_record_id, 'person' => $s?->name, 'is_me' => $s !== null && $s->userId === $this->userId(),
            'type' => $t instanceof LeaveType ? ['id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'kind' => $t->kind] : null,
            'from' => $r->starts_on->toDateString(), 'to' => $r->ends_on->toDateString(), 'start_half' => $r->start_half, 'end_half' => $r->end_half, 'days' => $r->days,
            'status' => $r->status, 'reason' => $r->reason, 'cover' => $r->cover_user_id !== null ? ['id' => $r->cover_user_id, 'name' => $names[$r->cover_user_id] ?? null] : null,
            'hand_over' => $r->hand_over, 'has_note' => $r->note_path !== null, 'note_needed' => $t instanceof LeaveType && $t->note_after_days !== null && $r->days > $t->note_after_days && $r->note_path === null,
            'approval_id' => $r->approval_request_id, 'decided_at' => $r->decided_at?->toIso8601String(), 'created_at' => $r->created_at->toIso8601String(),
            'can_cancel' => in_array($r->status, [LeaveRequest::PENDING, LeaveRequest::APPROVED], true) && ($r->status === LeaveRequest::PENDING || $r->starts_on->gte(SaDate::today())),
            'can_change_last_day' => $r->status === LeaveRequest::APPROVED && $r->ends_on->gte(SaDate::today())];
        if ($withClashes && $s !== null && $r->status === LeaveRequest::PENDING) {
            $out['clashes'] = $this->clashes($s, $r->starts_on, $r->ends_on);
        }

        return $out;
    }

    private function storeNote(LeaveRequest $r, UploadedFile $note): void
    {
        $ext = strtolower($note->getClientOriginalExtension());
        $mime = (string) $note->getMimeType();
        if (! in_array($ext, self::NOTE_TYPES, true) || ! (str_starts_with($mime, 'image/') || $mime === 'application/pdf') || (int) $note->getSize() > 8 * 1024 * 1024) {
            throw $this->invalid('note', 'Add a photo or PDF of the note, up to 8 MB.');
        }
        $path = sprintf('%s/%s/leave/%s/%s.%s', $r->group_id, $r->company_id, $r->id, Str::uuid7(), $ext);
        $this->disk()->putFileAs(dirname($path), $note, basename($path));
        if ($r->note_path !== null) {
            $this->disk()->delete($r->note_path);
        }
        $r->forceFill(['note_path' => $path, 'note_name' => mb_substr(basename(str_replace('\\', '/', $note->getClientOriginalName())), 0, 200)])->save();
    }

    /** @return list<StaffRef> */
    private function visiblePeople(string $companyId, bool $everyone = false): array
    {
        if (! in_array($companyId, $this->organisations->companyIds(), true) || $this->access->isGuestIn($companyId) || ! $this->people->isAssignable($this->userId(), $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see leave in this company.');
        }
        $me = $this->userId();
        $manage = $this->canManage($companyId);

        return array_values(array_filter($this->staff->current($companyId), fn (StaffRef $s): bool => $everyone || $manage || $s->managerId === $me || $s->userId === $me));
    }

    private function what(LeaveRequest $r, ?LeaveType $t): string
    {
        return ($t instanceof LeaveType ? $t->name.', ' : '').$this->range($r->starts_on, $r->ends_on).' ('.LeaveDesk::days($r->days).')';
    }

    private function range(Carbon $from, Carbon $to): string
    {
        return $from->isSameDay($to) ? $from->format('D j M') : $from->format('D j M').' – '.$to->format('D j M');
    }

    private function url(string $companyId, string $path): string
    {
        $host = $this->organisations->companyHost($companyId) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');

        return (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').$path;
    }

    private function canManage(string $companyId): bool
    {
        return in_array($companyId, $this->access->companiesWhere(Permissions::MANAGE), true) && ! $this->access->isGuestIn($companyId);
    }

    private function date(string $value, string $field): Carbon
    {
        try {
            $d = Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            $d = false;
        }

        return $d instanceof Carbon ? $d->startOfDay() : throw $this->invalid($field, 'Choose a date.');
    }

    private function notFound(): ProblemException
    {
        return new ProblemException(404, 'not_found', 'Not found', 'That leave isn’t available.');
    }

    private function invalid(string $field, string $message): ProblemException
    {
        return new ProblemException(422, 'validation', 'Some details need fixing', $message, ['errors' => [$field => [$message]]]);
    }

    private function userId(): string
    {
        $id = $this->auth->guard()->id();

        return is_string($id) ? $id : throw new \LogicException('Not signed in.');
    }
}
