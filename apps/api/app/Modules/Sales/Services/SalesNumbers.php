<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\Stage;
use App\Modules\Sales\Permissions;
use Illuminate\Support\Carbon;

/**
 * The sales numbers (Sprint 21E): won and lost by month, win rate, average
 * deal, forecast by expected close month, each person's deals and why deals
 * are lost. Every number can be clicked to see the deals behind it.
 */
final readonly class SalesNumbers
{
    public function __construct(private SalesAccess $access, private People $people) {}

    /** @return array<string, mixed> */
    public function dashboard(string $companyId, int $months = 6): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s deals.');
        $from = Carbon::now()->startOfMonth()->subMonths($months - 1);
        $closed = Deal::query()->where('company_id', $companyId)->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', $from)->get();
        $open = Deal::query()->where('company_id', $companyId)->where('status', 'open')->get();
        $chance = Stage::query()->where('company_id', $companyId)->pluck('probability', 'id');

        $byMonth = [];
        for ($i = 0; $i < $months; $i++) {
            $key = $from->copy()->addMonths($i)->format('Y-m');
            $in = $closed->filter(fn (Deal $d): bool => $d->closed_at?->format('Y-m') === $key);
            $byMonth[] = [
                'month' => $key,
                'won_count' => $in->where('status', 'won')->count(), 'won_minor' => (int) $in->where('status', 'won')->sum('value_minor'),
                'lost_count' => $in->where('status', 'lost')->count(), 'lost_minor' => (int) $in->where('status', 'lost')->sum('value_minor'),
            ];
        }
        $forecast = [];
        foreach ($open->groupBy(fn (Deal $d): string => $d->expected_close_on?->format('Y-m') ?? 'none') as $month => $deals) {
            $forecast[] = [
                'month' => $month === 'none' ? null : (string) $month,
                'count' => $deals->count(),
                'weighted_minor' => (int) $deals->sum(fn (Deal $d): int => intdiv($d->value_minor * (int) ($chance[$d->stage_id] ?? 0), 100)),
            ];
        }
        usort($forecast, fn (array $a, array $b): int => strcmp($a['month'] ?? '9999', $b['month'] ?? '9999'));

        $owners = array_values(array_unique(array_filter([...$open->pluck('owner_id')->all(), ...$closed->pluck('owner_id')->all()])));
        $names = $this->people->names($owners);
        $people = array_map(fn (string $id): array => [
            'id' => $id, 'name' => $names[$id] ?? '',
            'open_minor' => (int) $open->where('owner_id', $id)->sum('value_minor'),
            'won_minor' => (int) $closed->where('owner_id', $id)->where('status', 'won')->sum('value_minor'),
            'won_count' => $closed->where('owner_id', $id)->where('status', 'won')->count(),
        ], $owners);
        usort($people, fn (array $a, array $b): int => $b['won_minor'] <=> $a['won_minor'] ?: $b['open_minor'] <=> $a['open_minor']);

        $reasons = $closed->where('status', 'lost')->groupBy(fn (Deal $d): string => trim((string) $d->lost_reason) === '' ? 'No reason given' : (string) $d->lost_reason)
            ->map(fn ($g, $reason): array => ['reason' => (string) $reason, 'count' => $g->count(), 'value_minor' => (int) $g->sum('value_minor')])
            ->sortByDesc('count')->values()->take(6)->all();

        $won = $closed->where('status', 'won');

        return [
            'company_id' => $companyId,
            'months' => $byMonth,
            'forecast' => $forecast,
            'people' => $people,
            'lost_reasons' => $reasons,
            'totals' => [
                'win_rate' => $closed->count() > 0 ? (int) round($won->count() * 100 / $closed->count()) : null,
                'average_won_minor' => $won->count() > 0 ? intdiv((int) $won->sum('value_minor'), $won->count()) : null,
                'won_minor' => (int) $won->sum('value_minor'),
                'won_count' => $won->count(),
                'average_days_to_win' => $won->count() > 0 ? (int) round((float) $won->avg(fn (Deal $d): float => (float) $d->created_at?->diffInDays($d->closed_at ?? Carbon::now()))) : null,
            ],
        ];
    }

    /**
     * The deals behind a number: by status, month closed (or expected), and owner.
     *
     * @param  array{status?: string|null, month?: string|null, owner_id?: string|null, close_month?: string|null}  $filter
     * @return list<array<string, mixed>>
     */
    public function deals(string $companyId, array $filter): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s deals.');
        $q = Deal::query()->with('stage')->where('company_id', $companyId);
        if (($filter['status'] ?? null) !== null) {
            $q->where('status', $filter['status']);
        }
        if (($filter['owner_id'] ?? null) !== null) {
            $q->where('owner_id', $filter['owner_id']);
        }
        if (($filter['month'] ?? null) !== null) {
            $start = Carbon::createFromFormat('Y-m-d', $filter['month'].'-01')?->startOfDay() ?? Carbon::now();
            $q->whereBetween('closed_at', [$start, $start->copy()->endOfMonth()]);
        }
        if (array_key_exists('close_month', $filter) && $filter['close_month'] !== null) {
            $filter['close_month'] === 'none'
                ? $q->whereNull('expected_close_on')
                : $q->whereRaw("to_char(expected_close_on, 'YYYY-MM') = ?", [$filter['close_month']]);
        }
        $deals = $q->orderByDesc('value_minor')->limit(200)->get();
        $names = $this->people->names(array_values(array_unique(array_filter($deals->pluck('owner_id')->all()))));

        return array_values($deals->map(fn (Deal $d): array => [
            'id' => $d->id, 'title' => $d->title, 'value_minor' => $d->value_minor, 'status' => $d->status, 'stage' => $d->stage?->name,
            'owner' => $d->owner_id !== null ? ($names[$d->owner_id] ?? '') : null, 'lost_reason' => $d->lost_reason,
            'closed_at' => $d->closed_at?->toIso8601String(), 'expected_close_on' => $d->expected_close_on?->toDateString(),
        ])->all());
    }
}
