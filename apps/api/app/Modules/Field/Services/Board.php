<?php

declare(strict_types=1);

namespace App\Modules\Field\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Field\Models\Visit;
use App\Modules\Leave\Contracts\AwayDays;
use Illuminate\Support\Carbon;

/**
 * The dispatch board for a day (Sprint 42A, ADR-0118): a row per technician
 * with their visits on a timeline, the visits nobody has yet, and warnings
 * (two visits at once, someone on leave, a day longer than nine hours).
 * Route order puts a technician's day in a sensible order without maps.
 */
final readonly class Board
{
    public const DAY_START = '08:00';

    public const LONG_DAY_MINUTES = 540;

    public function __construct(private FieldAccess $access, private Visits $visits, private AwayDays $away, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function day(string $companyId, string $date): array
    {
        $this->access->assertDispatch($companyId);
        [$from, $to] = Visits::dayBounds($date);
        $techs = $this->access->technicians($companyId);
        $day = Visit::query()->where('company_id', $companyId)->whereBetween('starts_at', [$from, $to])->orderBy('starts_at')->get();
        $waiting = Visit::query()->where('company_id', $companyId)->whereIn('status', Visit::OPEN)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhereNull('technician_id'))->orderByRaw('starts_at is null')->orderBy('starts_at')->orderBy('created_at')->limit(200)->get();
        $late = Visit::query()->where('company_id', $companyId)->where('status', 'planned')->whereNotNull('technician_id')
            ->where('starts_at', '<', Carbon::now()->subMinutes(15))->where('starts_at', '>=', Carbon::now()->subDays(14))->where('starts_at', '<', $from)->orderBy('starts_at')->limit(50)->get();
        $away = $this->away->awayOn(array_column($techs, 'id'), $date);
        $presented = collect($this->visits->present($day->concat($waiting)->concat($late)->unique('id')->values(), []))->keyBy('id');

        $rows = [];
        foreach ($techs as $t) {
            $mine = $day->where('technician_id', $t['id'])->values();
            $warnings = [];
            if (in_array($t['id'], $away, true) && $mine->isNotEmpty()) {
                $warnings[] = ['kind' => 'away', 'text' => "{$t['name']} is on leave this day."];
            }
            for ($i = 1; $i < $mine->count(); $i++) {
                $a = $mine[$i - 1];
                $b = $mine[$i];
                if ($a->endsAt() !== null && $b->starts_at !== null && $b->starts_at->lt($a->endsAt())) {
                    $warnings[] = ['kind' => 'overlap', 'text' => 'Two visits at the same time: '.$b->starts_at->copy()->setTimezone(Visits::TZ)->format('H:i').'.', 'visit_ids' => [$a->id, $b->id]];
                }
            }
            $booked = (int) $mine->sum('minutes');
            if ($booked > self::LONG_DAY_MINUTES) {
                $warnings[] = ['kind' => 'long', 'text' => sprintf('%dh%02d booked, more than a 9-hour day.', intdiv($booked, 60), $booked % 60)];
            }
            $rows[] = ['id' => $t['id'], 'name' => $t['name'], 'away' => in_array($t['id'], $away, true), 'booked_minutes' => $booked,
                'visits' => array_values($mine->map(fn (Visit $v) => $presented[$v->id])->all()), 'warnings' => $warnings];
        }
        usort($rows, fn (array $x, array $y): int => [$x['away'], $x['visits'] === [], $x['name']] <=> [$y['away'], $y['visits'] === [], $y['name']]);

        return ['date' => $date, 'technicians' => $rows,
            'waiting' => array_values($waiting->map(fn (Visit $v) => $presented[$v->id])->all()),
            'late' => array_values($late->map(fn (Visit $v) => $presented[$v->id])->all()),
            'summary' => ['visits' => $day->count(), 'waiting' => $waiting->count(), 'late' => $late->count(), 'done' => $day->where('status', 'done')->count()]];
    }

    /**
     * Puts a technician's planned visits for the day in route order: visits in the same area
     * together, areas in the order their first visit was booked, and new times one after the
     * other from the first visit (or 08:00), with 30 minutes to get to a new area and 10 within one.
     *
     * @return array<string, mixed> the day's board
     */
    public function routeOrder(string $companyId, string $technicianId, string $date): array
    {
        $this->access->assertDispatch($companyId);
        [$from, $to] = Visits::dayBounds($date);
        $visits = Visit::query()->where('company_id', $companyId)->where('technician_id', $technicianId)->whereBetween('starts_at', [$from, $to])->orderBy('starts_at')->get();
        $fixed = $visits->where('status', '!=', 'planned');
        $planned = $visits->where('status', 'planned')->values();
        if ($planned->count() > 1) {
            $areaRank = [];
            foreach ($planned as $v) {
                $areaRank[mb_strtolower($v->area ?? '')] ??= count($areaRank);
            }
            $ordered = $planned->sortBy(fn (Visit $v): array => [$areaRank[mb_strtolower($v->area ?? '')], $v->starts_at !== null ? $v->starts_at->timestamp : 0])->values();
            $last = $fixed->sortByDesc(fn (Visit $v) => $v->starts_at?->timestamp)->first();
            $first = $planned->first();
            $clock = $last instanceof Visit && $last->endsAt() !== null ? $last->endsAt()->copy()->addMinutes(30)
                : ($first?->starts_at?->copy() ?? Carbon::parse($date.' '.self::DAY_START, Visits::TZ)->utc());
            $prevArea = $last instanceof Visit ? mb_strtolower($last->area ?? '') : null;
            foreach ($ordered as $v) {
                $area = mb_strtolower($v->area ?? '');
                if ($prevArea !== null) {
                    $clock = $clock->copy()->addMinutes($area !== '' && $area === $prevArea ? 10 : 30);
                }
                $v->starts_at = $clock->copy();
                $v->save();
                $clock = $clock->copy()->addMinutes($v->minutes);
                $prevArea = $area;
            }
            $this->audit->record('field.route.ordered', 'user', $technicianId, $companyId, ['after' => ['date' => $date, 'visits' => $ordered->count()]]);
        }

        return $this->day($companyId, $date);
    }
}
