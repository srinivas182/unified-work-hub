<?php

declare(strict_types=1);

namespace App\Modules\Staff\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\Invitations;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Staff\Events\StaffLeaving;
use App\Modules\Staff\Events\StaffLeft;
use App\Modules\Staff\Models\StaffRecord;
use App\Modules\Staff\Permissions;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Staff records and their onboarding and leaving checklists (Sprint 25D, ADR-0061).
 *
 * People with `staff.record.manage` keep a company's records; managers see their own team;
 * everyone sees their own record. Checklists are jobs built from the company's reusable checklists.
 */
final readonly class StaffRecords
{
    public const ONBOARDING = 'onboarding';

    public const STATUSES = [
        ['key' => 'to_do', 'name' => 'To do', 'category' => 'open'],
        ['key' => 'in_progress', 'name' => 'In progress', 'category' => 'active'],
        ['key' => 'done', 'name' => 'Done', 'category' => 'done'],
    ];

    public function __construct(
        private Jobs $jobs,
        private People $people,
        private Access $access,
        private Invitations $invitations,
        private Organisations $organisations,
        private AuditTrail $audit,
        private AuthFactory $auth,
    ) {}

    /** @return array<string, mixed> */
    public function list(?string $companyId, ?string $q, string $filter): array
    {
        $manageable = $this->manageable();
        if ($companyId !== null && ! in_array($companyId, $manageable, true) && ! in_array($companyId, $this->organisations->companyIds(), true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see staff in this company.');
        }
        $query = $this->visible()->orderBy('full_name');
        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }
        $q = trim((string) $q);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn (Builder $w) => $w->where('full_name', 'ilike', $like)->orWhere('job_title', 'ilike', $like)->orWhere('department', 'ilike', $like));
        }
        $rows = $this->present(array_values($query->limit(500)->get()->all()));
        $rows = array_values(array_filter($rows, fn (array $r): bool => match ($filter) {
            'joining' => in_array($r['status'], ['starting', 'onboarding'], true),
            'leaving' => $r['status'] === 'leaving',
            'left' => $r['status'] === 'left',
            default => $r['status'] !== 'left',
        }));
        $company = $companyId ?? ($manageable[0] ?? null);

        return [
            'can_manage' => $company !== null && in_array($company, $manageable, true),
            'manage_companies' => $manageable,
            'checklists' => $company !== null && in_array($company, $manageable, true) ? $this->jobs->checklists($company) : [],
            'managers' => $company !== null && in_array($company, $manageable, true) ? $this->people->assignable($company) : [],
            'counts' => $this->counts(),
            'records' => $rows,
        ];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        $r = $this->find($id);
        $out = $this->present([$r])[0];
        if ($this->canManage($r->company_id)) {
            $out['checklists'] = $this->jobs->checklists($r->company_id);
            $out['managers'] = $this->people->assignable($r->company_id);
        }

        return $out;
    }

    /** @return array<string, mixed> the signed-in person's own record, or null data when they have none */
    public function mine(): ?array
    {
        $r = StaffRecord::query()->where('user_id', $this->userId())->orderByDesc('start_date')->first();

        return $r instanceof StaffRecord ? $this->present([$r])[0] : null;
    }

    /**
     * Adds a new starter: the record, an onboarding job from a checklist (tasks due from the start date, given to the manager), and an invite.
     *
     * @param  array{company_id: string, full_name: string, job_title: string, department?: string|null, manager_id?: string|null, employment_type?: string|null,
     *     start_date: string, work_email?: string|null, work_phone?: string|null, first_day_note?: string|null, checklist_id?: string|null, invite?: bool, user_id?: string|null}  $d
     * @return array{record: array<string, mixed>, invite: array{link: string, whatsapp_url: string|null}|null}
     */
    public function create(array $d): array
    {
        $companyId = $d['company_id'];
        $this->assertManage($companyId);
        $fields = $this->clean($companyId, $d);
        $invite = (bool) ($d['invite'] ?? false);
        // Someone already in the workspace: link them now instead of inviting them (Sprint 56C).
        $existing = isset($d['user_id']) && is_string($d['user_id']) && $d['user_id'] !== '' ? $d['user_id'] : null;
        if ($existing !== null) {
            if (! $this->people->isAssignable($existing, $companyId)) {
                throw $this->invalid('user_id', 'Choose someone who works in this company.');
            }
            if (StaffRecord::query()->where('company_id', $companyId)->where('user_id', $existing)->whereNull('end_date')->exists()) {
                throw $this->invalid('user_id', 'They already have a staff record here.');
            }
            $fields['user_id'] = $existing;
            $invite = false;
        }
        if ($invite && $fields['work_email'] === null && $fields['work_phone'] === null) {
            throw $this->invalid('work_email', 'Add a work email or cell number to invite them.');
        }

        return DB::transaction(function () use ($companyId, $fields, $d, $invite): array {
            $r = StaffRecord::query()->create($fields + ['company_id' => $companyId, 'created_by' => $this->userId()]);
            if (($d['checklist_id'] ?? null) !== null) {
                $r->forceFill(['onboarding_job_id' => $this->checklistJob($r, (string) $d['checklist_id'], 'Onboarding: ', $r->start_date)->id])->save();
            }
            $this->audit->record('staff.record.created', 'staff_record', $r->id, $companyId, ['after' => ['job_title' => $r->job_title, 'start_date' => $r->start_date->toDateString()]]);
            $sent = $invite ? $this->sendInvite($r) : null;

            return ['record' => $this->present([$r])[0], 'invite' => $sent];
        });
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function update(string $id, array $d): array
    {
        $r = $this->find($id);
        $this->assertManage($r->company_id);
        $fields = $this->clean($r->company_id, $d + ['full_name' => $r->full_name, 'job_title' => $r->job_title, 'start_date' => $r->start_date->toDateString()], partial: $d);
        $before = array_intersect_key($r->only(array_keys($fields)), $fields);
        $r->fill($fields)->save();
        $this->audit->record('staff.record.updated', 'staff_record', $r->id, $r->company_id, ['before' => array_map($this->plain(...), $before), 'after' => array_map($this->plain(...), $fields)]);

        return $this->show($r->id);
    }

    /** @return array{record: array<string, mixed>, invite: array{link: string, whatsapp_url: string|null}} */
    public function invite(string $id): array
    {
        $r = $this->find($id);
        $this->assertManage($r->company_id);
        if ($r->user_id !== null) {
            throw new ProblemException(409, 'conflict', 'Already joined', 'They’ve already joined.');
        }
        if ($r->work_email === null && $r->work_phone === null) {
            throw $this->invalid('work_email', 'Add a work email or cell number to invite them.');
        }
        $sent = $this->sendInvite($r);

        return ['record' => $this->present([$r])[0], 'invite' => $sent];
    }

    /**
     * Sets a last day and starts a leaving checklist (tasks due from the last day).
     * Identity and Payroll hear about it (StaffLeaving): their access to the
     * company ends when the last day is over, and they aren't paid for periods
     * after it. A last day already in the past is dealt with straight away.
     *
     * @return array<string, mixed>
     */
    public function leaving(string $id, string $endDate, ?string $checklistId): array
    {
        $r = $this->find($id);
        $this->assertManage($r->company_id);
        $end = $this->date($endDate, 'end_date');
        if ($end->lt($r->start_date)) {
            throw $this->invalid('end_date', 'The last day can’t be before they started.');
        }
        DB::transaction(function () use ($r, $end, $checklistId): void {
            $before = $r->end_date?->toDateString();
            $r->end_date = $end;
            if ($checklistId !== null && $r->leaving_job_id === null) {
                $r->leaving_job_id = $this->checklistJob($r, $checklistId, 'Leaving: ', $end)->id;
            }
            if ($r->left_at !== null && ! $end->lt(SaDate::today())) {
                $r->left_at = null; // The last day moved later: they haven't left yet.
            }
            $r->save();
            $this->audit->record('staff.record.leaving', 'staff_record', $r->id, $r->company_id, ['before' => ['end_date' => $before], 'after' => ['end_date' => $end->toDateString()]]);
            StaffLeaving::dispatch($r->group_id, $r->company_id, $r->id, $r->user_id, $end->toDateString());
        });
        $this->processLeavers($r->id);

        return $this->show($r->id);
    }

    /**
     * Everyone (or this one record) whose last day is over and who hasn't
     * been dealt with: marks them left once and tells Identity and Payroll
     * (StaffLeft). Runs in the workspace's context from the hourly sweep.
     */
    public function processLeavers(?string $recordId = null): int
    {
        $done = 0;
        $query = StaffRecord::query()->whereNotNull('end_date')->where('end_date', '<', SaDate::todayString())->whereNull('left_at');
        if ($recordId !== null) {
            $query->whereKey($recordId);
        }
        foreach ($query->pluck('id') as $id) {
            DB::transaction(function () use ($id, &$done): void {
                $r = StaffRecord::query()->whereKey($id)->whereNull('left_at')->lockForUpdate()->first();
                $lastDay = $r instanceof StaffRecord ? $r->end_date?->toDateString() : null;
                if (! $r instanceof StaffRecord || $lastDay === null) {
                    return; // Someone else got there first.
                }
                $r->forceFill(['left_at' => Carbon::now()])->save();
                $this->audit->record('staff.record.left', 'staff_record', $r->id, $r->company_id, ['after' => ['end_date' => $lastDay]]);
                StaffLeft::dispatch($r->group_id, $r->company_id, $r->id, $r->user_id, $lastDay);
                $done++;
            });
        }

        return $done;
    }

    /** The invite was accepted: link the record to the new member (Identity's InvitationAccepted). */
    public function joined(string $invitationId, string $userId): void
    {
        foreach (StaffRecord::query()->where('invitation_id', $invitationId)->whereNull('user_id')->get() as $r) {
            $r->forceFill(['user_id' => $userId])->save();
            // Their own checklist tasks ("the person it's about") move to them now they can see them.
            foreach (array_filter([$r->onboarding_job_id, $r->leaving_job_id]) as $jobId) {
                $this->jobs->assignSubjectTasks($jobId, $userId);
            }
            $this->audit->record('staff.record.joined', 'staff_record', $r->id, $r->company_id);
        }
    }

    private function checklistJob(StaffRecord $r, string $checklistId, string $prefix, Carbon $from): JobRef
    {
        $this->jobs->ensureType($r->company_id, self::ONBOARDING, 'Onboarding and leaving', self::STATUSES, 'to_do');
        $owner = $r->manager_id ?? $this->userId();
        $when = $prefix === 'Leaving: ' ? 'Last day '.$from->format('j M Y') : 'Starts '.$from->format('j M Y');
        $ref = $this->jobs->createJob($r->company_id, self::ONBOARDING, $prefix.$r->full_name, trim("{$r->job_title}. {$when}.".($r->first_day_note !== null && $prefix !== 'Leaving: ' ? "\n\nFirst day: {$r->first_day_note}" : '')),
            'normal', null, $owner, 'staff', $r->id, 'Staff record', true);
        $this->jobs->applyChecklist($ref->id, $checklistId, $from, $owner, $r->user_id);

        return $ref;
    }

    /** @return array{link: string, whatsapp_url: string|null} */
    private function sendInvite(StaffRecord $r): array
    {
        $result = $this->invitations->inviteStaff($r->company_id, $r->work_email, $r->work_email === null ? $r->work_phone : null);
        $r->forceFill(['invitation_id' => $result['invitation_id']])->save();
        $this->audit->record('staff.record.invited', 'staff_record', $r->id, $r->company_id, ['after' => ['by' => $r->work_email !== null ? 'email' : 'phone']]);

        return ['link' => $result['link'], 'whatsapp_url' => $result['whatsapp_url']];
    }

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, mixed>|null  $partial  when updating, only the keys sent are changed
     * @return array<string, mixed>
     */
    private function clean(string $companyId, array $d, ?array $partial = null): array
    {
        $has = fn (string $k): bool => $partial === null || array_key_exists($k, $partial);
        $str = fn (string $k): ?string => isset($d[$k]) && is_string($d[$k]) && trim($d[$k]) !== '' ? trim($d[$k]) : null;
        $out = [];
        foreach (['full_name', 'job_title'] as $k) {
            if ($has($k)) {
                $out[$k] = $str($k) ?? throw $this->invalid($k, 'This is needed.');
            }
        }
        foreach (['department', 'first_day_note'] as $k) {
            if ($has($k)) {
                $out[$k] = $str($k);
            }
        }
        if ($has('employment_type')) {
            $type = $str('employment_type') ?? 'permanent';
            $out['employment_type'] = in_array($type, StaffRecord::TYPES, true) ? $type : throw $this->invalid('employment_type', 'Choose permanent, fixed term, part time or contractor.');
        }
        if ($has('start_date')) {
            $out['start_date'] = $this->date((string) ($d['start_date'] ?? ''), 'start_date');
        }
        if ($has('manager_id')) {
            $m = $str('manager_id');
            if ($m !== null && ! $this->people->isAssignable($m, $companyId)) {
                throw $this->invalid('manager_id', 'Choose a manager who works in this company.');
            }
            $out['manager_id'] = $m;
        }
        if ($has('work_email')) {
            $e = $str('work_email');
            if ($e !== null && filter_var($e, FILTER_VALIDATE_EMAIL) === false) {
                throw $this->invalid('work_email', 'Check the email address.');
            }
            $out['work_email'] = $e !== null ? mb_strtolower($e) : null;
        }
        if ($has('work_phone')) {
            $p = $str('work_phone');
            $out['work_phone'] = $p === null ? null : (Identifier::normalisePhone($p) ?? throw $this->invalid('work_phone', 'Check the cell number, e.g. 082 555 0101.'));
        }

        return $out;
    }

    /**
     * @param  list<StaffRecord>  $records
     * @return list<array<string, mixed>>
     */
    private function present(array $records): array
    {
        $jobIds = array_values(array_filter(array_merge(...array_map(fn (StaffRecord $r): array => [$r->onboarding_job_id, $r->leaving_job_id], $records ?: [])) ?: []));
        $refs = $jobIds === [] ? [] : $this->jobs->findForPlatform($jobIds);
        $progress = $this->jobs->taskProgress($jobIds);
        $names = $this->people->names(array_values(array_unique(array_filter(array_map(fn (StaffRecord $r): ?string => $r->manager_id, $records)))));
        $companies = $this->organisations->companyNames();
        $manageable = $this->manageable();
        $me = $this->userId();
        $today = SaDate::today();
        $list = fn (?string $jobId): ?array => $jobId !== null && isset($refs[$jobId])
            ? ['job_id' => $jobId, 'reference' => $refs[$jobId]->reference, 'open' => $refs[$jobId]->isOpen()] + ($progress[$jobId] ?? ['done' => 0, 'total' => 0, 'overdue' => 0])
            : null;

        return array_map(function (StaffRecord $r) use ($list, $names, $companies, $manageable, $me, $today): array {
            $on = $list($r->onboarding_job_id);
            $off = $list($r->leaving_job_id);
            $status = match (true) {
                $r->end_date !== null && $r->end_date->lt($today) => 'left',
                $r->end_date !== null || ($off !== null && $off['open']) => 'leaving',
                $r->start_date->gt($today) => 'starting',
                $on !== null && $on['open'] && $on['done'] < $on['total'] => 'onboarding',
                default => 'active',
            };
            $manage = in_array($r->company_id, $manageable, true);
            $contact = $manage || $r->manager_id === $me || $r->user_id === $me;

            return ['id' => $r->id, 'company_id' => $r->company_id, 'company' => $companies[$r->company_id] ?? null, 'full_name' => $r->full_name, 'job_title' => $r->job_title,
                'department' => $r->department, 'manager' => $r->manager_id !== null ? ['id' => $r->manager_id, 'name' => $names[$r->manager_id] ?? null] : null,
                'employment_type' => $r->employment_type, 'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date?->toDateString(),
                'work_email' => $contact ? $r->work_email : null, 'work_phone' => $contact ? $r->work_phone : null, 'first_day_note' => $contact ? $r->first_day_note : null,
                'status' => $status, 'joined' => $r->user_id !== null, 'invited' => $r->invitation_id !== null,
                'onboarding' => $on, 'leaving' => $off, 'can_manage' => $manage];
        }, $records);
    }

    /** @return array{joining: int, leaving: int, total: int} */
    private function counts(): array
    {
        $today = SaDate::todayString();
        $base = fn () => $this->visible()->where(fn (Builder $w) => $w->whereNull('end_date')->orWhere('end_date', '>=', $today));

        return ['joining' => $base()->where('start_date', '>', $today)->count(), 'leaving' => $base()->whereNotNull('end_date')->count(), 'total' => $base()->count()];
    }

    /** @return Builder<StaffRecord> */
    private function visible(): Builder
    {
        $me = $this->userId();
        $manageable = $this->manageable();

        return StaffRecord::query()->where(fn (Builder $w) => $w->whereIn('company_id', $manageable === [] ? ['00000000-0000-0000-0000-000000000000'] : $manageable)
            ->orWhere('manager_id', $me)->orWhere('user_id', $me));
    }

    private function find(string $id): StaffRecord
    {
        $r = $this->visible()->find($id);

        return $r instanceof StaffRecord ? $r : throw new ProblemException(404, 'not_found', 'Not found', 'That staff record isn’t available.');
    }

    /** @return list<string> */
    private function manageable(): array
    {
        return array_values(array_filter($this->access->companiesWhere(Permissions::MANAGE), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    private function canManage(string $companyId): bool
    {
        return in_array($companyId, $this->manageable(), true);
    }

    private function assertManage(string $companyId): void
    {
        if (! $this->canManage($companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t add or change staff records in this company.');
        }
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

    private function plain(mixed $v): mixed
    {
        return $v instanceof Carbon ? $v->toDateString() : $v;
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
