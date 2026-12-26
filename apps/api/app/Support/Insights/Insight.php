<?php

declare(strict_types=1);

namespace App\Support\Insights;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Helpers for module insights (Sprint 53, ADR-0146). */
final class Insight
{
    public const TZ = 'Africa/Johannesburg';

    /**
     * One KPI tile. Format: count, money (minor units, rand), percent, days, hours.
     * Tone: good, warn, bad or neutral.
     *
     * @return array{key: string, label: string, value: int|float|null, format: string, tone: string, hint: string|null, link: string|null}
     */
    public static function kpi(string $key, string $label, int|float|null $value, string $format = 'count', string $tone = 'neutral', ?string $hint = null, ?string $link = null): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'format' => $format, 'tone' => $tone, 'hint' => $hint, 'link' => $link];
    }

    /**
     * Gives the KPI a series names (`series.kpi`) that series as its trend line (Sprint 53H).
     *
     * @param  array<string, mixed>  $insights
     * @return array<string, mixed>
     */
    public static function decorate(array $insights): array
    {
        $series = $insights['series'] ?? null;
        if (! is_array($series) || ! is_string($series['kpi'] ?? null) || ! is_array($series['points'] ?? null) || ! is_array($insights['kpis'] ?? null)) {
            return $insights;
        }
        $points = array_values(array_filter($series['points'], fn (mixed $p): bool => is_array($p) && is_string($p['key'] ?? null) && (is_int($p['value'] ?? null) || is_float($p['value'] ?? null))));
        foreach ($insights['kpis'] as $i => $kpi) {
            if (is_array($kpi) && ($kpi['key'] ?? null) === $series['kpi']) {
                $values = array_map(fn (array $p): int|float => $p['value'], $points);
                $n = count($values);
                $prev = $n > 1 ? $values[$n - 2] : 0;
                $insights['kpis'][$i] = $kpi + ['spark' => $values, 'delta' => $prev > 0 ? (int) round((($values[$n - 1] ?? 0) - $prev) / $prev * 100) : null];
            }
        }

        return $insights;
    }

    /**
     * How busy each weekday and hour was over the last N weeks, in South African time (Sprint 53H):
     * rows Monday to Sunday, columns 07:00 to 18:00.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     * @return array{title: string, rows: list<string>, cols: list<string>, values: list<list<int>>}
     */
    public static function weekHours(Builder $query, string $column, string $title, int $weeks = 8): array
    {
        $from = Carbon::now(self::TZ)->startOfWeek()->subWeeks($weeks - 1)->utc();
        $at = $column." at time zone 'Africa/Johannesburg'";
        $rows = (clone $query)->toBase()->where($column, '>=', $from)
            ->selectRaw('extract(isodow from '.$at.')::int as d, extract(hour from '.$at.')::int as h, count(*) as n')
            ->groupBy('d', 'h')->get();
        $values = array_fill(0, 7, array_fill(0, 12, 0));
        foreach ($rows as $r) {
            $d = (int) $r->d - 1;
            $h = (int) $r->h - 7;
            if ($d >= 0 && $d < 7 && $h >= 0 && $h < 12) {
                $values[$d][$h] = (int) $r->n;
            }
        }

        return ['title' => $title, 'rows' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
            'cols' => array_map(fn (int $h): string => sprintf('%02d', $h), range(7, 18)), 'values' => $values];
    }

    /**
     * Upcoming dates for a timeline strip, soonest first (Sprint 53H). A date already past is "bad",
     * within 30 days "warn", later "neutral".
     *
     * @param  iterable<array{0: \DateTimeInterface|string, 1: string}>  $dates  pairs of date and label
     * @return array{title: string, items: list<array{date: string, label: string, tone: string}>}
     */
    public static function timeline(string $title, iterable $dates, int $limit = 8): array
    {
        $today = Carbon::now(self::TZ)->startOfDay();
        $items = [];
        foreach ($dates as [$date, $label]) {
            $d = $date instanceof \DateTimeInterface ? Carbon::instance(\DateTime::createFromInterface($date))->setTimezone(self::TZ) : Carbon::parse($date, self::TZ);
            $days = (int) $today->diffInDays($d->copy()->startOfDay(), false);
            $items[] = ['date' => $d->toDateString(), 'label' => $label, 'tone' => $days < 0 ? 'bad' : ($days <= 30 ? 'warn' : 'neutral')];
        }
        usort($items, fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return ['title' => $title, 'items' => array_slice($items, 0, $limit)];
    }

    /**
     * Marks a target on a percent KPI's meter (Sprint 53H).
     *
     * @param  array{key: string, label: string, value: int|float|null, format: string, tone: string, hint: string|null, link: string|null}  $kpi
     * @return array{key: string, label: string, value: int|float|null, format: string, tone: string, hint: string|null, link: string|null, target: int|float}
     */
    public static function target(array $kpi, int|float $target): array
    {
        return $kpi + ['target' => $target];
    }

    /** "bad" when the value is above zero, else "good": for things that should be zero. */
    public static function zeroIsGood(int|float|null $value): string
    {
        return ($value ?? 0) > 0 ? 'bad' : 'good';
    }

    /**
     * Counts (or sums) per week for the last N weeks, oldest first, by Monday in South African time.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * Column names are literals from the calling code, never user input. A plain date column
     * (no time) is grouped as it is; a timestamp is first moved to South African time.
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     * @param  literal-string|null  $sum
     * @return list<array{key: string, value: int|float}>
     */
    public static function weekly(Builder $query, string $column, int $weeks = 8, ?string $sum = null, bool $dateOnly = false): array
    {
        $start = Carbon::now(self::TZ)->startOfWeek()->subWeeks($weeks - 1);
        $at = $dateOnly ? $column : $column." at time zone 'Africa/Johannesburg'";
        $rows = (clone $query)->toBase()->where($column, '>=', $dateOnly ? $start->toDateString() : $start->copy()->utc())
            ->selectRaw("to_char(date_trunc('week', ".$at."), 'YYYY-MM-DD') as wk, ".($sum !== null ? 'coalesce(sum('.$sum.'), 0)' : 'count(*)').' as n')
            ->groupBy('wk')->pluck('n', 'wk');
        $out = [];
        for ($i = 0; $i < $weeks; $i++) {
            $wk = $start->copy()->addWeeks($i)->toDateString();
            $v = $rows[$wk] ?? 0;
            $out[] = ['key' => $wk, 'value' => $sum === null ? (int) $v : round((float) $v, 1)];
        }

        return $out;
    }

    /**
     * The companies to count: the one asked for if the person may see it, otherwise all they may see.
     *
     * @param  list<string>  $allowed
     * @return list<string>
     *
     * @throws AuthorizationException when that leaves none
     */
    public static function companies(array $allowed, ?string $companyId, string $message = 'You can’t see these numbers here.'): array
    {
        $out = $companyId !== null ? array_values(array_intersect($allowed, [$companyId])) : array_values(array_unique($allowed));

        return $out === [] ? throw new AuthorizationException($message) : $out;
    }

    /**
     * Weekly sums of a money column, in whole rands, for a chart.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     * @param  literal-string  $sum
     * @return list<array{key: string, value: int|float}>
     */
    public static function weeklyRands(Builder $query, string $column, string $sum, bool $dateOnly = false): array
    {
        return array_map(fn (array $p): array => ['key' => $p['key'], 'value' => (int) round($p['value'] / 100)], self::weekly($query, $column, sum: $sum, dateOnly: $dateOnly));
    }

    /**
     * Counts by status (or kind), largest first, in plain words, for a split.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string>  $words
     * @return list<array{label: string, value: int}>
     */
    public static function byStatus(Builder $query, array $words, string $column = 'status'): array
    {
        $rows = $query->toBase()->selectRaw($column === 'kind' ? 'kind as k, count(*) as n' : 'status as k, count(*) as n')->groupBy('k')->orderByDesc('n')->limit(6)->pluck('n', 'k');
        $out = [];
        foreach ($rows as $k => $n) {
            $out[] = ['label' => $words[(string) $k] ?? ucfirst(str_replace('_', ' ', (string) $k)), 'value' => (int) $n];
        }

        return $out;
    }

    public static function startOfToday(): Carbon
    {
        return Carbon::now(self::TZ)->startOfDay()->utc();
    }

    public static function startOfWeek(): Carbon
    {
        return Carbon::now(self::TZ)->startOfWeek()->utc();
    }

    public static function startOfMonth(): Carbon
    {
        return Carbon::now(self::TZ)->startOfMonth()->utc();
    }
}
