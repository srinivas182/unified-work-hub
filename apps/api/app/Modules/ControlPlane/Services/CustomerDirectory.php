<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\ControlPlane\Data\CustomerSummary;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final readonly class CustomerDirectory implements Customers
{
    public function __construct(private CellClient $cells) {}

    public function search(?string $query, ?string $status, int $perPage = 50): LengthAwarePaginator
    {
        $builder = DirectoryGroup::query()->with(['cell', 'primaryHost'])->orderByDesc('created_at');
        if ($status !== null) {
            $builder->where('status', $status);
        }
        if ($query !== null && $query !== '') {
            $term = '%'.addcslashes($query, '%_\\').'%';
            $builder->where(fn (Builder $q) => $q->where('name', 'ilike', $term)->orWhere('slug', 'ilike', $term)
                ->orWhereHas('hosts', fn (Builder $h) => $h->where('host', 'ilike', $term)));
        }

        return $builder->paginate($perPage)->through(fn (DirectoryGroup $g): CustomerSummary => self::summary($g));
    }

    public function find(string $groupId): ?CustomerSummary
    {
        $group = DirectoryGroup::query()->with(['cell', 'primaryHost'])->find($groupId);

        return $group === null ? null : self::summary($group);
    }

    public function overview(int $weeks = 12): array
    {
        $byStatus = DirectoryGroup::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n): int => (int) $n)->all();

        $start = now()->startOfWeek()->subWeeks($weeks - 1);
        $perWeek = DirectoryGroup::query()->where('created_at', '>=', $start)
            ->selectRaw("to_char(date_trunc('week', created_at), 'YYYY-MM-DD') as week, count(*) as n")
            ->groupBy('week')->pluck('n', 'week')->all();
        $series = [];
        for ($i = 0; $i < $weeks; $i++) {
            $week = $start->copy()->addWeeks($i)->toDateString();
            $series[] = ['week' => $week, 'count' => (int) ($perWeek[$week] ?? 0)];
        }

        $seats = (int) DirectoryGroup::query()->sum('paid_seats');
        $guests = (int) DirectoryGroup::query()->sum('guests');

        // A cell is healthy when its customers reported usage in the last day.
        $stale = now()->subDay();
        $cells = Cell::query()->orderBy('key')->get()->map(fn (Cell $cell): array => [
            'key' => $cell->key,
            'region' => $cell->region,
            'status' => $cell->status,
            'customers' => DirectoryGroup::query()->where('cell_id', $cell->id)->count(),
            'not_reporting' => DirectoryGroup::query()->where('cell_id', $cell->id)->where('status', '!=', 'suspended')
                ->where(fn (Builder $q) => $q->whereNull('usage_reported_at')->orWhere('usage_reported_at', '<', $stale))->count(),
        ])->values()->all();

        return [
            'by_status' => $byStatus,
            'new_per_week' => $series,
            'paid_seats' => $seats,
            'guests' => $guests,
            'cells' => array_values($cells),
        ];
    }

    public function paidSeats(array $groupIds): array
    {
        if ($groupIds === []) {
            return [];
        }

        return DirectoryGroup::query()->whereIn('group_id', $groupIds)->pluck('paid_seats', 'group_id')
            ->map(fn ($n): int => (int) $n)->all();
    }

    public function setStatus(string $groupId, string $status, ?string $reason, ?string $message = null): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/status", ['status' => $status, 'reason' => $reason, 'message' => $message]);
        // The cell reports back through the directory; record it now so HQ sees it at once.
        $group->forceFill(['status' => $status])->save();
    }

    public function newSince(\DateTimeInterface $since): int
    {
        return DirectoryGroup::query()->where('created_at', '>=', $since)->count();
    }

    public function pushFeatures(string $groupId, array $features): array
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $response = $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/features", ['features' => $features]);
        $data = $response->json('data');

        return is_array($data) ? array_map(static fn (mixed $v): bool => (bool) $v, $data) : [];
    }

    public function pushEntitlements(string $groupId, array $entitlements): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/entitlements", $entitlements);
    }

    public function pushCredit(string $groupId, string $reference, array $split): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/credits/topups/{$reference}", ['split' => $split]);
    }

    public function pushFeedback(string $groupId, string $itemId, string $status, ?string $reply, ?int $rewardMinor = null): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/feedback/{$itemId}", ['status' => $status, 'reply' => $reply, 'reward' => $rewardMinor]);
    }

    public function pushSecurityNotice(string $groupId, string $noticeId, array $notice): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/security-notices/{$noticeId}", $notice);
    }

    private static function summary(DirectoryGroup $g): CustomerSummary
    {
        return new CustomerSummary(
            groupId: $g->group_id,
            name: $g->name,
            slug: $g->slug,
            status: $g->status,
            cell: $g->cell->key ?? '',
            region: $g->cell->region ?? '',
            primaryHost: $g->primaryHost?->host,
            paidSeats: $g->paid_seats,
            guests: $g->guests,
            companies: $g->companies,
            usageReportedAt: $g->usage_reported_at,
            createdAt: $g->created_at,
            stage: (string) ($g->getAttribute('stage') ?? 'live'),
            wentLiveAt: $g->went_live_at,
        );
    }
}
