<?php

declare(strict_types=1);

namespace App\Modules\Property\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Property\Models\Lease;
use App\Modules\Property\Models\LeaseDue;
use App\Modules\Property\Models\Unit;
use App\Modules\Property\Notifications\LeaseComing;
use App\Modules\Property\Permissions;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Leases (Sprint 28A, ADR-0070): dates, rent, deposit and yearly escalation,
 * with reminders so nothing is left to memory:
 *
 * - renewal 90, 60 and 30 days before the end (in time for the Consumer
 *   Protection Act's 40–80 business-day notice on fixed-term leases);
 * - escalation 30 days before each anniversary, with the new rent;
 * - 14 days before the end: send the tenant their ingoing report, so they can
 *   fix things before moving out;
 * - 7 days before the end: book the joint outgoing inspection (the Rental
 *   Housing Act asks for it within three days before the tenant leaves).
 */
final readonly class Leases
{
    public const TZ = 'Africa/Johannesburg';

    public function __construct(
        private PropertyAccess $property,
        private People $people,
        private AuditTrail $audit,
        private TenantContextManager $tenancy,
    ) {}

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    public function save(string $unitId, ?string $id, array $d): array
    {
        $unit = Unit::query()->whereIn('company_id', $this->property->companies())->find($unitId);
        if (! $unit instanceof Unit) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This unit doesn’t exist or you can’t see it.');
        }
        $this->property->assert(Permissions::MANAGE, $unit->company_id, 'Only owners, admins and property managers change leases.');
        $lease = $id !== null ? Lease::query()->where('unit_id', $unit->id)->find($id) : null;
        if ($id !== null && ! $lease instanceof Lease) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This lease doesn’t exist.');
        }
        $name = PropertyAccess::clean($d['tenant_name'] ?? null, 120);
        if ($name === null) {
            throw PropertyAccess::invalid('tenant_name', 'Enter the tenant’s name.');
        }
        $email = PropertyAccess::clean($d['tenant_email'] ?? null, 190);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw PropertyAccess::invalid('tenant_email', 'Enter the tenant’s email address, or leave it empty.');
        }
        try {
            $starts = Carbon::parse((string) ($d['starts_on'] ?? ''))->startOfDay();
            $ends = Carbon::parse((string) ($d['ends_on'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            throw PropertyAccess::invalid('ends_on', 'Choose when the lease starts and ends.');
        }
        if ($ends->lte($starts)) {
            throw PropertyAccess::invalid('ends_on', 'The lease must end after it starts.');
        }
        $rent = (int) ($d['rent_minor'] ?? 0);
        if ($rent <= 0) {
            throw PropertyAccess::invalid('rent_minor', 'Enter the monthly rent.');
        }
        $values = ['tenant_name' => $name, 'tenant_phone' => PropertyAccess::phone($d['tenant_phone'] ?? null), 'tenant_email' => $email,
            'starts_on' => $starts->toDateString(), 'ends_on' => $ends->toDateString(), 'rent_minor' => $rent,
            'deposit_minor' => max(0, (int) ($d['deposit_minor'] ?? 0)), 'escalation_bp' => max(0, min(5000, (int) ($d['escalation_bp'] ?? 0)))];

        $lease = DB::transaction(function () use ($unit, $lease, $values): Lease {
            if (! $lease instanceof Lease && Lease::query()->where('unit_id', $unit->id)->where('status', 'active')->lockForUpdate()->exists()) {
                throw new ProblemException(409, 'has-lease', 'Lease still running', 'End the current lease first; a unit has one lease at a time.');
            }
            $lease = $lease ?? new Lease(['company_id' => $unit->company_id, 'unit_id' => $unit->id, 'status' => 'active', 'reminded' => []]);
            $lease->fill($values)->save();

            return $lease;
        });
        $this->schedule($lease);
        $this->audit->record('property.lease.saved', 'property_lease', $lease->id, $lease->company_id, ['after' => ['ends_on' => $values['ends_on'], 'rent_minor' => $rent]]);

        return $this->present($lease);
    }

    /** @return array<string, mixed> */
    public function end(string $id): array
    {
        $lease = Lease::query()->whereIn('company_id', $this->property->companies())->find($id);
        if (! $lease instanceof Lease) {
            throw new ProblemException(404, 'not-found', 'Not found', 'This lease doesn’t exist.');
        }
        $this->property->assert(Permissions::MANAGE, $lease->company_id, 'Only owners, admins and property managers end leases.');
        $lease->forceFill(['status' => 'ended', 'ended_at' => now()])->save();
        LeaseDue::query()->where('lease_id', $lease->id)->delete();
        $this->audit->record('property.lease.ended', 'property_lease', $lease->id, $lease->company_id);

        return $this->present($lease);
    }

    /**
     * Every reminder of a lease, in date order: [key, date, kind, days before].
     *
     * @return list<array{key: string, on: Carbon, kind: string, days: int, about: Carbon}>
     */
    public static function reminders(Lease $l): array
    {
        $out = [];
        $add = function (string $kind, Carbon $about, int $days) use (&$out): void {
            $on = $about->copy()->subDays($days);
            $out[] = ['key' => $kind.':'.$on->toDateString(), 'on' => $on, 'kind' => $kind, 'days' => $days, 'about' => $about];
        };
        foreach ([90, 60, 30] as $days) {
            $add('renewal', $l->ends_on->copy(), $days);
        }
        if ($l->escalation_bp > 0) {
            for ($year = 1, $at = $l->starts_on->copy()->addYear(); $at->lt($l->ends_on); $year++, $at = $l->starts_on->copy()->addYears($year)) {
                $add('escalation', $at->copy(), 30);
            }
        }
        $add('ingoing_copy', $l->ends_on->copy(), 14);
        $add('outgoing', $l->ends_on->copy(), 7);
        usort($out, fn (array $a, array $b): int => $a['on'] <=> $b['on']);

        return $out;
    }

    /** The rent after the escalations that have happened by this date. */
    public static function rentOn(Lease $l, Carbon $on): int
    {
        $years = 0;
        for ($at = $l->starts_on->copy()->addYear(); $at->lte($on) && $at->lt($l->ends_on); $at->addYear()) {
            $years++;
        }
        $rent = $l->rent_minor;
        for ($i = 0; $i < $years; $i++) {
            $rent = (int) round($rent * (10000 + $l->escalation_bp) / 10000);
        }

        return $rent;
    }

    /** Keeps the scheduler's row at the next reminder not yet sent. */
    public function schedule(Lease $l): void
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $today = self::today();
        $next = null;
        foreach (self::reminders($l) as $r) {
            if (! in_array($r['key'], $l->reminded, true) && $r['about']->gte($today)) {
                $next = $r['on']->lt($today) ? $today : $r['on'];
                break;
            }
        }
        if ($l->status !== 'active' || $next === null) {
            LeaseDue::query()->where('lease_id', $l->id)->delete();

            return;
        }
        LeaseDue::query()->updateOrCreate(['lease_id' => $l->id], ['group_id' => $context->groupId, 'remind_on' => $next->toDateString()]);
    }

    /**
     * Sends the reminders due today for these leases (the scheduler calls this inside the workspace).
     *
     * @param  list<string>  $leaseIds
     */
    public function remindDue(array $leaseIds): int
    {
        $today = self::today();
        $sent = 0;
        foreach (Lease::query()->whereIn('id', $leaseIds)->where('status', 'active')->get() as $l) {
            $unit = Unit::query()->find($l->unit_id);
            if (! $unit instanceof Unit) {
                continue;
            }
            $reminded = $l->reminded;
            foreach (self::reminders($l) as $r) {
                // Only today's (or a missed one whose date hasn't passed yet), once.
                if (in_array($r['key'], $reminded, true) || $r['on']->gt($today) || $r['about']->lt($today)) {
                    continue;
                }
                $reminded[] = $r['key'];
                $this->people->notify($this->property->managers($l->company_id), new LeaseComing($r['kind'], Units::name($unit), $l->tenant_name,
                    $r['about']->format('D j M Y'), (int) $today->diffInDays($r['about']), $r['kind'] === 'escalation' ? self::rentOn($l, $r['about']) : null,
                    $this->property->webUrl($l->company_id, '/properties/'.$unit->id)));
                $sent++;
            }
            $l->forceFill(['reminded' => array_values($reminded)])->save();
            $this->schedule($l);
        }

        return $sent;
    }

    /** Today in South Africa, as a date like the lease's own dates (midnight, app time zone). */
    public static function today(): Carbon
    {
        return Carbon::parse(Carbon::now(self::TZ)->toDateString());
    }

    /** @return array<string, mixed> */
    public function summary(Lease $l): array
    {
        return ['id' => $l->id, 'tenant_name' => $l->tenant_name, 'ends_on' => $l->ends_on->toDateString(), 'rent_minor' => self::rentOn($l, self::today()),
            'days_left' => (int) self::today()->diffInDays($l->ends_on, false)];
    }

    /** @return array<string, mixed> */
    public function present(Lease $l): array
    {
        $today = self::today();
        $next = null;
        foreach (self::reminders($l) as $r) {
            if (! in_array($r['key'], $l->reminded, true) && $r['about']->gte($today)) {
                $next = ['kind' => $r['kind'], 'on' => ($r['on']->lt($today) ? $today : $r['on'])->toDateString()];
                break;
            }
        }

        return ['id' => $l->id, 'unit_id' => $l->unit_id, 'tenant_name' => $l->tenant_name, 'tenant_phone' => $l->tenant_phone, 'tenant_email' => $l->tenant_email,
            'starts_on' => $l->starts_on->toDateString(), 'ends_on' => $l->ends_on->toDateString(), 'rent_minor' => $l->rent_minor, 'rent_now_minor' => self::rentOn($l, $today),
            'deposit_minor' => $l->deposit_minor, 'escalation_bp' => $l->escalation_bp, 'status' => $l->status,
            'days_left' => (int) $today->diffInDays($l->ends_on, false), 'next_reminder' => $l->status === 'active' ? $next : null];
    }
}
