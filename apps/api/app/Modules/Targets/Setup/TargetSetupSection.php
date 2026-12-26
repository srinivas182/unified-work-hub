<?php

declare(strict_types=1);

namespace App\Modules\Targets\Setup;

use App\Modules\Targets\Models\TargetRule;
use App\Modules\Targets\Models\WorkingHours;
use App\Support\Setup\SetupRefs;
use App\Support\Setup\SetupSection;

/** Copying time targets and working hours (Sprint 48A, ADR-0139). Named people in escalations become the job's owner. */
final readonly class TargetSetupSection implements SetupSection
{
    public function key(): string
    {
        return 'targets';
    }

    public function label(): string
    {
        return 'Time targets and working hours';
    }

    public function export(array $refs): array
    {
        $scope = fn ($q) => $q->whereIn('company_id', array_keys($refs))->orWhereNull('company_id');
        $items = [];
        foreach (WorkingHours::query()->where($scope)->get() as $h) {
            $items[] = ['kind' => 'hours', 'company' => $h->company_id === null ? SetupRefs::GROUP : '@company:'.$refs[$h->company_id], 'timezone' => $h->timezone,
                'week' => $h->week, 'public_holidays' => $h->public_holidays, 'closed_days' => $h->closed_days];
        }
        foreach (TargetRule::query()->where($scope)->orderBy('created_at')->get() as $r) {
            $escalation = array_map(fn (array $step): array => ['after_minutes' => (int) $step['after_minutes'],
                'to' => array_map(fn (array $to): array => ($to['kind'] ?? null) === 'job_owner' ? ['kind' => 'owner'] : $to, SetupRefs::out($step['to'], $refs))], $r->escalation);
            $items[] = ['kind' => 'rule', 'company' => $r->company_id === null ? SetupRefs::GROUP : '@company:'.$refs[$r->company_id], 'name' => $r->name,
                'job_type' => $r->job_type, 'priority' => $r->priority, 'respond_minutes' => $r->respond_minutes, 'resolve_minutes' => $r->resolve_minutes,
                'pause_statuses' => $r->pause_statuses, 'remind_at' => $r->remind_at, 'warn_at' => $r->warn_at, 'escalation' => $escalation, 'active' => $r->active];
        }

        return $items;
    }

    public function describe(array $items): array
    {
        return array_map(fn (array $i): string => ($i['kind'] ?? null) === 'hours'
            ? 'Working hours ('.SetupRefs::text($i, 'timezone', 40, 'Africa/Johannesburg').')'
            : 'Time target “'.SetupRefs::text($i, 'name', 80, '?').'”: finish within '.self::hours((int) ($i['resolve_minutes'] ?? 0)), $items);
    }

    public function import(array $items): array
    {
        $added = $skipped = 0;
        foreach ($items as $i) {
            $company = SetupRefs::owner($i);
            if ($company === false) {
                $skipped++;

                continue;
            }
            if (($i['kind'] ?? null) === 'hours') {
                $tz = SetupRefs::text($i, 'timezone', 40, 'Africa/Johannesburg');
                if (WorkingHours::query()->where('company_id', $company)->exists() || ! in_array($tz, \DateTimeZone::listIdentifiers(), true) || ! is_array($i['week'] ?? null)) {
                    $skipped++;

                    continue;
                }
                WorkingHours::create(['company_id' => $company, 'timezone' => $tz, 'week' => self::week((array) $i['week']), 'public_holidays' => (bool) ($i['public_holidays'] ?? true),
                    'closed_days' => array_values(array_filter((array) ($i['closed_days'] ?? []), fn (mixed $d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1))]);
                $added++;

                continue;
            }
            $name = SetupRefs::text($i, 'name', 80);
            $resolve = (int) ($i['resolve_minutes'] ?? 0);
            if ($name === null || $resolve < 1 || TargetRule::query()->where('company_id', $company)->where('name', $name)->exists()) {
                $skipped++;

                continue;
            }
            $escalation = [];
            foreach (array_slice((array) ($i['escalation'] ?? []), 0, 5) as $step) {
                $to = array_values(array_filter((array) (is_array($step) ? ($step['to'] ?? []) : []), fn (mixed $t): bool => is_array($t) && in_array($t['kind'] ?? null, ['owner', 'role'], true)));
                if (is_array($step) && $to !== []) {
                    $escalation[] = ['after_minutes' => max(1, (int) ($step['after_minutes'] ?? 60)), 'to' => array_map(fn (array $t): array => $t['kind'] === 'role' ? ['kind' => 'role', 'role' => (string) SetupRefs::text($t, 'role', 40, 'company_admin')] : ['kind' => 'owner'], $to)];
                }
            }
            TargetRule::create(['company_id' => $company, 'name' => $name, 'job_type' => SetupRefs::text($i, 'job_type', 40), 'priority' => SetupRefs::text($i, 'priority', 10),
                'respond_minutes' => is_int($i['respond_minutes'] ?? null) ? $i['respond_minutes'] : null, 'resolve_minutes' => $resolve,
                'pause_statuses' => array_values(array_filter((array) ($i['pause_statuses'] ?? []), 'is_string')), 'remind_at' => min(99, max(1, (int) ($i['remind_at'] ?? 50))),
                'warn_at' => min(99, max(1, (int) ($i['warn_at'] ?? 75))), 'escalation' => $escalation, 'active' => (bool) ($i['active'] ?? true)]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'notes' => []];
    }

    /**
     * Only well-formed opening times: weekday 1 to 7, up to three [from, to] pairs of HH:MM.
     *
     * @param  array<array-key, mixed>  $week
     * @return array<int, list<array{0: string, 1: string}>>
     */
    private static function week(array $week): array
    {
        $out = [];
        for ($day = 1; $day <= 7; $day++) {
            $times = [];
            foreach (array_slice((array) ($week[$day] ?? $week[(string) $day] ?? []), 0, 3) as $pair) {
                if (is_array($pair) && count($pair) === 2 && is_string($pair[0] ?? null) && is_string($pair[1] ?? null)
                    && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $pair[0]) === 1 && preg_match('/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', $pair[1]) === 1) {
                    $times[] = [$pair[0], $pair[1]];
                }
            }
            $out[$day] = $times;
        }

        return $out;
    }

    private static function hours(int $minutes): string
    {
        return $minutes % 60 === 0 ? ($minutes / 60).' working hours' : $minutes.' working minutes';
    }
}
