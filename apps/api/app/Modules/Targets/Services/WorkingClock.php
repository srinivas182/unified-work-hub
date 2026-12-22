<?php

declare(strict_types=1);

namespace App\Modules\Targets\Services;

use App\Modules\Targets\Contracts\WorkingTime;
use App\Modules\Targets\Models\WorkingHours;
use App\Modules\Targets\Support\SouthAfricanHolidays;
use Carbon\CarbonImmutable;

/** Counts working minutes using the company's hours (or the group's, or Mon–Fri 08:00–17:00). */
final class WorkingClock implements WorkingTime
{
    /** Longest span we walk, so a calendar with no open hours can't loop forever. */
    private const MAX_DAYS = 800;

    /** @var array<string, array{timezone: string, week: array<int, list<array{0: string, 1: string}>>, public_holidays: bool, closed_days: list<string>}> */
    private array $cache = [];

    public function minutesBetween(?string $companyId, \DateTimeInterface $from, \DateTimeInterface $to): int
    {
        $hours = $this->hours($companyId);
        $tz = $hours['timezone'];
        $start = CarbonImmutable::instance($from)->setTimezone($tz);
        $end = CarbonImmutable::instance($to)->setTimezone($tz);
        if ($end <= $start) {
            return 0;
        }
        $total = 0;
        $day = $start->startOfDay();
        for ($i = 0; $day < $end && $i < self::MAX_DAYS; $i++, $day = $day->addDay()) {
            foreach ($this->intervals($hours, $day) as [$open, $close]) {
                $a = max($open, $start);
                $b = min($close, $end);
                if ($b > $a) {
                    $total += intdiv($b->getTimestamp() - $a->getTimestamp(), 60);
                }
            }
        }

        return $total;
    }

    public function addMinutes(?string $companyId, \DateTimeInterface $from, int $minutes): \DateTimeImmutable
    {
        $hours = $this->hours($companyId);
        $start = CarbonImmutable::instance($from)->setTimezone($hours['timezone']);
        $left = max(0, $minutes);
        $day = $start->startOfDay();
        for ($i = 0; $i < self::MAX_DAYS; $i++, $day = $day->addDay()) {
            foreach ($this->intervals($hours, $day) as [$open, $close]) {
                $a = max($open, $start);
                if ($close <= $a) {
                    continue;
                }
                $available = intdiv($close->getTimestamp() - $a->getTimestamp(), 60);
                if ($left <= $available) {
                    return $a->addMinutes($left)->utc();
                }
                $left -= $available;
            }
        }

        return $start->addDays(self::MAX_DAYS)->utc();
    }

    /** Forget cached hours (after they change). */
    public function forget(): void
    {
        $this->cache = [];
    }

    /**
     * @param  array{timezone: string, week: array<int, list<array{0: string, 1: string}>>, public_holidays: bool, closed_days: list<string>}  $hours
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function intervals(array $hours, CarbonImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        if (in_array($date, $hours['closed_days'], true) || ($hours['public_holidays'] && SouthAfricanHolidays::is($date))) {
            return [];
        }
        $out = [];
        $weekday = $day->dayOfWeekIso;
        if (! array_key_exists($weekday, $hours['week'])) {
            return [];
        }
        foreach ($hours['week'][$weekday] as [$open, $close]) {
            [$oh, $om] = array_map(intval(...), explode(':', $open));
            [$ch, $cm] = array_map(intval(...), explode(':', $close));
            $out[] = [$day->setTime($oh, $om), $ch === 24 ? $day->addDay() : $day->setTime($ch, $cm)];
        }

        return $out;
    }

    /** @return array{timezone: string, week: array<int, list<array{0: string, 1: string}>>, public_holidays: bool, closed_days: list<string>} */
    private function hours(?string $companyId): array
    {
        $key = $companyId ?? '-';
        if (! isset($this->cache[$key])) {
            $row = ($companyId !== null ? WorkingHours::query()->where('company_id', $companyId)->first() : null)
                ?? WorkingHours::query()->whereNull('company_id')->first();
            /** @var array{timezone: string, week: array<int, list<array{0: string, 1: string}>>, public_holidays: bool, closed_days: list<string>} $hours */
            $hours = $row !== null
                ? ['timezone' => $row->timezone, 'week' => $row->week, 'public_holidays' => $row->public_holidays, 'closed_days' => $row->closed_days]
                : WorkingHours::defaults();
            $this->cache[$key] = $hours;
        }

        return $this->cache[$key];
    }
}
