<?php

declare(strict_types=1);

namespace App\Modules\Leave\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\Access;
use App\Modules\Identity\Contracts\People;
use App\Modules\Leave\Models\Adjustment;
use App\Modules\Leave\Models\ClosedDay;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Models\Profile;
use App\Modules\Leave\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Contracts\StaffRef;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Carbon;

/**
 * Leave types and balances (Sprint 26A, ADR-0063). Everyone sees their own
 * balances; managers their team's; people with `leave.manage` everyone's in
 * the company, and they set leave up.
 */
final readonly class LeaveDesk
{
    public const COLORS = ['#0f766e', '#b45309', '#7c3aed', '#db2777', '#64748b', '#2563eb', '#16a34a', '#dc2626', '#0891b2', '#ca8a04'];

    public function __construct(
        private Policies $policies,
        private Calendar $calendar,
        private Balances $balances,
        private StaffDirectory $staff,
        private Access $access,
        private Organisations $organisations,
        private AuditTrail $audit,
        private AuthFactory $auth,
        private People $people,
        private Ledger $ledger,
    ) {}

    /** @return array<string, mixed> the signed-in person's leave: their record, balances and the next public holidays */
    public function mine(?string $companyId): array
    {
        $s = $this->staff->forUser($this->userId(), $companyId);
        if ($s !== null) {
            $this->policies->ensure($s->companyId);
        }

        return ['record' => $s !== null ? $this->person($s) : null, 'balances' => $s !== null ? $this->balances->all($s) : [],
            'types' => $s !== null ? $this->types($s->companyId) : [],
            'holidays' => $this->upcoming($s->companyId ?? null), 'can_manage' => $this->manageable() !== []];
    }

    /** @return array<string, mixed> balances for the people the signed-in person may see in a company */
    public function team(string $companyId): array
    {
        $this->assertMember($companyId);
        $this->policies->ensure($companyId);
        $me = $this->userId();
        $manage = $this->canManage($companyId);
        $people = array_values(array_filter($this->staff->current($companyId), fn (StaffRef $s): bool => $manage || $s->managerId === $me || $s->userId === $me));

        // Everyone's leave in a few queries, however big the team (Sprint 26D).
        $names = $this->organisations->companyNames();

        return ['can_manage' => $manage, 'types' => $this->types($companyId),
            'people' => $this->ledger->with($companyId, array_map(fn (StaffRef $s): string => $s->id, $people),
                fn (): array => array_map(fn (StaffRef $s): array => $this->person($s, $names) + ['balances' => $this->balances->all($s)], $people))];
    }

    /** @return array<string, mixed> the leave set-up for a company (people who manage leave) */
    public function settings(string $companyId): array
    {
        $this->assertManage($companyId);
        $s = $this->policies->ensure($companyId);
        $year = (int) SaDate::today()->year;

        return ['company_id' => $companyId, 'work_days' => array_values(array_map('intval', $s->work_days)), 'max_away' => $s->max_away,
            'types' => array_values(LeaveType::query()->where('company_id', $companyId)->orderBy('position')->get()->map(fn (LeaveType $t): array => $this->presentType($t))->all()),
            'closed_days' => array_values(ClosedDay::query()->where('company_id', $companyId)->where('date', '>=', SaDate::today()->subMonths(1)->toDateString())->orderBy('date')->get()
                ->map(fn (ClosedDay $c): array => ['id' => $c->id, 'date' => $c->date->toDateString(), 'name' => $c->name])->all()),
            'holidays' => array_map(fn (string $d, string $n): array => ['date' => $d, 'name' => $n], array_keys($h = Holidays::southAfrica($year) + Holidays::southAfrica($year + 1)), array_values($h))];
    }

    /**
     * @param  list<int>  $workDays
     * @return array<string, mixed>
     */
    public function saveWorkDays(string $companyId, array $workDays): array
    {
        $this->assertManage($companyId);
        $s = $this->policies->ensure($companyId);
        $days = $this->cleanDays($workDays);
        $before = $s->work_days;
        $s->forceFill(['work_days' => $days])->save();
        $this->audit->record('leave.settings.changed', 'leave_settings', $s->id, $companyId, ['before' => ['work_days' => $before], 'after' => ['work_days' => $days]]);

        return $this->settings($companyId);
    }

    /**
     * How many people in a team may be away at once (null: no limit); approvers are warned past it.
     *
     * @return array<string, mixed>
     */
    public function saveMaxAway(string $companyId, ?int $max): array
    {
        $this->assertManage($companyId);
        $s = $this->policies->ensure($companyId);
        $s->forceFill(['max_away' => $max !== null && $max > 0 ? $max : null])->save();
        $this->audit->record('leave.settings.changed', 'leave_settings', $s->id, $companyId, ['after' => ['max_away' => $s->max_away]]);

        return $this->settings($companyId);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function saveType(?string $id, string $companyId, array $d): array
    {
        $t = $id !== null ? (LeaveType::query()->find($id) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That leave type isn’t available.')) : null;
        $companyId = $t->company_id ?? $companyId;
        $this->assertManage($companyId);
        $this->policies->ensure($companyId);
        $t ??= new LeaveType(['company_id' => $companyId, 'kind' => 'custom', 'cycle_months' => 12, 'accrual' => 'upfront', 'counts' => 'working', 'active' => true,
            'position' => (int) LeaveType::query()->where('company_id', $companyId)->max('position') + 1, 'color' => self::COLORS[5]]);
        $fields = array_intersect_key($d, array_flip(['name', 'color', 'paid', 'active', 'days_per_cycle', 'weeks_per_cycle', 'accrual', 'carry_over', 'carry_max', 'carry_months', 'note_after_days']));
        if (isset($fields['name'])) {
            $fields['name'] = mb_substr(trim((string) $fields['name']), 0, 60);
        }
        // The legal minimums can be made more generous, never less.
        if (in_array($t->kind, ['annual', 'sick'], true) && isset($fields['weeks_per_cycle'])) {
            $min = $t->kind === 'annual' ? 3.0 : 6.0;
            if ((float) $fields['weeks_per_cycle'] < $min) {
                throw $this->invalid('weeks_per_cycle', $t->kind === 'annual' ? 'Annual leave can’t be less than 3 weeks a year (the BCEA minimum).' : 'Sick leave can’t be less than 6 weeks in 3 years (the BCEA minimum).');
            }
        }
        if ($t->kind === 'family' && isset($fields['days_per_cycle']) && (float) $fields['days_per_cycle'] < 3) {
            throw $this->invalid('days_per_cycle', 'Family responsibility leave can’t be less than 3 days a year (the BCEA minimum).');
        }
        if ($t->kind === 'custom' && $t->exists === false && empty($fields['name'])) {
            throw $this->invalid('name', 'Give the leave type a name.');
        }
        $before = $t->exists ? array_intersect_key($t->only(array_keys($fields)), $fields) : [];
        $t->fill($fields)->save();
        $this->audit->record($id === null ? 'leave.type.created' : 'leave.type.changed', 'leave_type', $t->id, $companyId, ['before' => $before, 'after' => $fields]);

        return $this->presentType($t->refresh());
    }

    /** @return array<string, mixed> */
    public function addClosedDay(string $companyId, string $date, string $name): array
    {
        $this->assertManage($companyId);
        $d = $this->date($date, 'date');
        if (ClosedDay::query()->where('company_id', $companyId)->where('date', $d->toDateString())->exists()) {
            throw $this->invalid('date', 'That day is already a company day off.');
        }
        $c = ClosedDay::query()->create(['company_id' => $companyId, 'date' => $d, 'name' => mb_substr(trim($name), 0, 80)]);
        $this->audit->record('leave.closed_day.added', 'leave_closed_day', $c->id, $companyId, ['after' => ['date' => $d->toDateString(), 'name' => $c->name]]);

        return $this->settings($companyId);
    }

    /** @return array<string, mixed> */
    public function removeClosedDay(string $id): array
    {
        $c = ClosedDay::query()->find($id) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That day isn’t available.');
        $this->assertManage($c->company_id);
        $c->delete();
        $this->audit->record('leave.closed_day.removed', 'leave_closed_day', $id, $c->company_id, ['before' => ['date' => $c->date->toDateString()]]);

        return $this->settings($c->company_id);
    }

    /**
     * How many days some leave would take and what's left after (Sprint 26A; 26B turns it into a request).
     *
     * @return array<string, mixed>
     */
    public function count(?string $recordId, string $typeId, string $from, string $to, bool $startHalf, bool $endHalf): array
    {
        $s = $recordId !== null ? $this->visibleRecord($recordId) : ($this->staff->forUser($this->userId()) ?? throw new ProblemException(404, 'no_record', 'No staff record', 'You don’t have a staff record yet. Ask HR or the owner to add you.'));
        $t = LeaveType::query()->where('company_id', $s->companyId)->find($typeId) ?? throw $this->invalid('type_id', 'Choose a leave type.');
        $f = $this->date($from, 'from');
        $e = $this->date($to, 'to');
        if ($e->lt($f)) {
            throw $this->invalid('to', 'The last day can’t be before the first.');
        }
        if ($f->diffInDays($e) > 400) {
            throw $this->invalid('to', 'Choose up to about a year at a time.');
        }
        $c = $this->calendar->count($s->companyId, $this->calendar->workDays($s->companyId, $s->id), $t->counts, $f, $e, $startHalf, $endHalf);
        $balance = $this->balances->forType($s, $t, $f);
        $after = ($balance['tracked'] ?? false) ? round((float) $balance['available'] - (float) ($balance['booked'] ?? 0) - $c['days'], 2) : null;

        return ['days' => $c['days'], 'excluded' => $c['excluded'], 'type' => $this->presentType($t), 'balance' => $balance, 'after' => $after,
            'enough' => $after === null || $after >= 0, 'note_needed' => $t->note_after_days !== null && $c['days'] > $t->note_after_days,
            'summary' => $this->summary($t, $c['days'], $c['excluded'], $after)];
    }

    /**
     * A correction to someone's balance (opening balances, agreed extra days).
     *
     * @return array<string, mixed>
     */
    public function adjust(string $recordId, string $typeId, float $days, string $reason): array
    {
        $s = $this->visibleRecord($recordId);
        $this->assertManage($s->companyId);
        $t = LeaveType::query()->where('company_id', $s->companyId)->find($typeId) ?? throw $this->invalid('type_id', 'Choose a leave type.');
        if ($days === 0.0 || abs($days) > 365) {
            throw $this->invalid('days', 'Add or take away between 0.5 and 365 days.');
        }
        $a = Adjustment::query()->create(['company_id' => $s->companyId, 'staff_record_id' => $s->id, 'leave_type_id' => $t->id, 'days' => round($days * 2) / 2,
            'effective_on' => SaDate::today(), 'reason' => mb_substr(trim($reason), 0, 200), 'created_by' => $this->userId()]);
        $this->audit->record('leave.balance.adjusted', 'staff_record', $s->id, $s->companyId, ['after' => ['type' => $t->name, 'days' => $a->days, 'reason' => $a->reason]]);

        return $this->person($s) + ['balances' => $this->balances->all($s)];
    }

    /**
     * @param  list<int>  $workDays
     * @return array<string, mixed>
     */
    public function savePersonWorkDays(string $recordId, array $workDays): array
    {
        $s = $this->visibleRecord($recordId);
        $this->assertManage($s->companyId);
        $days = $this->cleanDays($workDays);
        Profile::query()->updateOrCreate(['staff_record_id' => $s->id], ['company_id' => $s->companyId, 'work_days' => $days]);
        $this->audit->record('leave.profile.changed', 'staff_record', $s->id, $s->companyId, ['after' => ['work_days' => $days]]);

        return $this->person($s) + ['balances' => $this->balances->all($s)];
    }

    // --- helpers ---

    /** @param list<array{date: string, reason: string}> $excluded */
    private function summary(LeaveType $t, float $days, array $excluded, ?float $after): string
    {
        $d = self::days($days);
        $parts = ["This takes {$d} of {$t->name}."];
        $holidays = array_values(array_filter($excluded, fn (array $x): bool => str_starts_with($x['reason'], 'Public holiday') || str_starts_with($x['reason'], 'Company day off')));
        if ($holidays !== []) {
            $parts[] = count($holidays) === 1 ? Carbon::parse($holidays[0]['date'])->format('j M').' isn’t counted ('.mb_strtolower(explode(': ', $holidays[0]['reason'])[0]).').'
                : count($holidays).' days aren’t counted (public holidays or company days off).';
        }
        if ($after !== null) {
            $parts[] = $after >= 0 ? 'You’ll have '.self::days($after).' left.' : 'That’s '.self::days(-$after).' more than you have.';
        }

        return implode(' ', $parts);
    }

    public static function days(float $d): string
    {
        $n = rtrim(rtrim(number_format($d, 2, '.', ''), '0'), '.');

        return $n.' '.($n === '1' ? 'day' : 'days');
    }

    /**
     * @param  array<string, string>|null  $names  company names, when already loaded
     * @return array<string, mixed>
     */
    private function person(StaffRef $s, ?array $names = null): array
    {
        $names ??= $this->organisations->companyNames();

        return ['id' => $s->id, 'company_id' => $s->companyId, 'company' => $names[$s->companyId] ?? null, 'name' => $s->name, 'job_title' => $s->jobTitle,
            'start_date' => $s->startDate, 'work_days' => $this->calendar->workDays($s->companyId, $s->id), 'is_me' => $s->userId === $this->userId()];
    }

    /** @return list<array<string, mixed>> */
    private function types(string $companyId): array
    {
        return array_values(LeaveType::query()->where('company_id', $companyId)->where('active', true)->orderBy('position')->get()->map(fn (LeaveType $t): array => $this->presentType($t))->all());
    }

    /** @return array<string, mixed> */
    private function presentType(LeaveType $t): array
    {
        return ['id' => $t->id, 'kind' => $t->kind, 'name' => $t->name, 'color' => $t->color, 'paid' => $t->paid, 'weeks_per_cycle' => $t->weeks_per_cycle,
            'days_per_cycle' => $t->days_per_cycle, 'cycle_months' => $t->cycle_months, 'accrual' => $t->accrual, 'carry_over' => $t->carry_over, 'carry_max' => $t->carry_max,
            'carry_months' => $t->carry_months, 'note_after_days' => $t->note_after_days, 'min_service_months' => $t->min_service_months, 'counts' => $t->counts,
            'active' => $t->active, 'legal' => in_array($t->kind, ['annual', 'sick', 'family', 'parental'], true), 'rule' => $this->rule($t)];
    }

    /** The rule in plain words. */
    private function rule(LeaveType $t): string
    {
        return match ($t->kind) {
            'annual' => $this->num($t->weeks_per_cycle).' weeks a year of your working days (15 days on a 5-day week)'.($t->accrual === 'monthly' ? ', earned monthly' : '').($t->carry_over ? '; what’s left carries over for '.$t->carry_months.' months' : '').'.',
            'sick' => $this->num($t->weeks_per_cycle).' weeks of your working days every 3 years (30 days on a 5-day week); 1 day for every 26 worked in the first 6 months'.($t->note_after_days !== null ? '; a note after '.$t->note_after_days.' days off' : '').'.',
            'family' => $this->num($t->days_per_cycle).' days a year for a birth, a sick child or a death in the family, after '.($t->min_service_months ?? 4).' months, for people working 4+ days a week.',
            'parental' => '4 months and 10 days around a birth or adoption, shared between the parents'.($t->paid ? '; paid by the company.' : '; paid by UIF.'),
            'unpaid' => 'Agreed with a manager; not paid.',
            default => ($t->days_per_cycle !== null ? $this->num($t->days_per_cycle).' days every '.($t->cycle_months === 12 ? 'year' : $t->cycle_months.' months') : 'No set number of days').($t->paid ? '; paid.' : '; not paid.'),
        };
    }

    private function num(?float $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }

    /** @return list<array{date: string, name: string}> the next few public holidays and company days off */
    private function upcoming(?string $companyId): array
    {
        $today = SaDate::today();
        $off = $companyId !== null ? $this->calendar->daysOff($companyId, $today, $today->copy()->addMonths(6))
            : array_map(fn (string $n): string => 'Public holiday: '.$n, Holidays::southAfrica($today->year) + Holidays::southAfrica($today->year + 1));
        ksort($off);
        $out = [];
        foreach ($off as $d => $why) {
            if ($d >= $today->toDateString() && count($out) < 5) {
                $out[] = ['date' => $d, 'name' => (string) preg_replace('/^(Public holiday|Company day off): /', '', $why), 'company' => str_starts_with($why, 'Company')];
            }
        }

        return $out;
    }

    /** Sprint 53E: the staff record if the signed-in person may see its leave, otherwise null. */
    public function seeRecord(string $recordId): ?StaffRef
    {
        try {
            return $this->visibleRecord($recordId);
        } catch (ProblemException) {
            return null;
        }
    }

    private function visibleRecord(string $recordId): StaffRef
    {
        $s = $this->staff->find($recordId);
        if ($s === null || ! ($this->canManage($s->companyId) || $s->managerId === $this->userId() || $s->userId === $this->userId())) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That person isn’t available.');
        }

        return $s;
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
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t set up leave in this company.');
        }
    }

    private function assertMember(string $companyId): void
    {
        if (! in_array($companyId, $this->organisations->companyIds(), true) || $this->access->isGuestIn($companyId) || ! $this->people->isAssignable($this->userId(), $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t see leave in this company.');
        }
    }

    /**
     * @param  list<int>  $days
     * @return list<int>
     */
    private function cleanDays(array $days): array
    {
        $out = array_values(array_unique(array_filter(array_map('intval', $days), fn (int $d): bool => $d >= 1 && $d <= 7)));
        sort($out);
        if ($out === []) {
            throw $this->invalid('work_days', 'Choose at least one working day.');
        }

        return $out;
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
