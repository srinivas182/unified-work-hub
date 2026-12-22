<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\ControlPlane\Data\CustomerSummary;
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

    public function setStatus(string $groupId, string $status, ?string $reason): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/status", ['status' => $status, 'reason' => $reason]);
        // The cell reports back through the directory; record it now so HQ sees it at once.
        $group->forceFill(['status' => $status])->save();
    }

    public function pushFeatures(string $groupId, array $features): array
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $response = $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/features", ['features' => $features]);
        $data = $response->json('data');

        return is_array($data) ? array_map(static fn (mixed $v): bool => (bool) $v, $data) : [];
    }

    public function pushFeedback(string $groupId, string $itemId, string $status, ?string $reply): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        $this->cells->put($group->cell ?? throw new \LogicException('Group without a cell.'), "groups/{$groupId}/feedback/{$itemId}", ['status' => $status, 'reply' => $reply]);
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
        );
    }
}
