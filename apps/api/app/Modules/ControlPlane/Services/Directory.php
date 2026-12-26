<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Services;

use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Events\CustomerAdded;
use App\Modules\ControlPlane\Models\Cell;
use App\Modules\ControlPlane\Models\DirectoryGroup;
use App\Modules\ControlPlane\Models\DirectoryHost;
use App\Modules\ControlPlane\Models\FinderEntry;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/** The customer directory: which cell hosts which group, and at which web addresses. */
final readonly class Directory
{
    public function __construct(
        private EdgeRoutePublisher $edge,
        private FinderHasher $hasher,
        private CellPlacement $placement,
    ) {}

    /**
     * Records a group as reported by its cell. A group can only be updated by
     * the cell that hosts it.
     *
     * @param  list<array{host: string, is_primary: bool}>  $hosts
     */
    public function syncGroup(string $cellKey, string $groupId, string $slug, string $status, array $hosts, ?string $name = null, ?int $companies = null, ?string $referralCode = null): DirectoryGroup
    {
        $cell = Cell::query()->where('key', $cellKey)->firstOrFail();

        return DB::transaction(function () use ($cell, $groupId, $slug, $status, $hosts, $name, $companies, $referralCode): DirectoryGroup {
            $group = DirectoryGroup::query()->lockForUpdate()->find($groupId);
            if ($group !== null && $group->cell_id !== $cell->id) {
                throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can update it.');
            }

            if ($group === null) {
                // Sprint 46A: the referral is only taken when the workspace first appears (first touch, never changed later).
                $group = new DirectoryGroup(['group_id' => $groupId, 'cell_id' => $cell->id, 'referral_code' => $referralCode]);
                DB::afterCommit(static fn () => event(new CustomerAdded($groupId, $referralCode)));
                // Sprint 47A-3: a new workspace may fill its cell; send the next sign-up somewhere with room.
                DB::afterCommit(fn () => $this->placement->refresh());
            }
            $group->fill(array_filter(['slug' => $slug, 'status' => $status, 'name' => $name, 'companies' => $companies], static fn (mixed $v): bool => $v !== null))->save();

            $wanted = collect($hosts)->keyBy(fn (array $h): string => strtolower($h['host']));
            foreach ($wanted as $host => $data) {
                $owner = DirectoryHost::query()->find($host);
                if ($owner !== null && $owner->group_id !== $groupId) {
                    throw new ProblemException(409, 'host-taken', 'Web address in use', "{$host} already belongs to another workspace.");
                }
                DirectoryHost::query()->updateOrCreate(['host' => $host], ['group_id' => $groupId, 'is_primary' => $data['is_primary']]);
                DB::afterCommit(fn () => $this->edge->put($host, ['cell' => $cell->key, 'group' => $groupId]));
            }

            DirectoryHost::query()->where('group_id', $groupId)->whereNotIn('host', $wanted->keys()->all())->get()
                ->each(function (DirectoryHost $stale): void {
                    $stale->delete();
                    DB::afterCommit(fn () => $this->edge->delete($stale->host));
                });

            return $group;
        });
    }

    /** Seat counts reported by the hosting cell (guests are counted apart: they're free). */
    public function syncUsage(string $cellKey, string $groupId, int $paidSeats, int $guests): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        if ($group->cell?->key !== $cellKey) {
            throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can update it.');
        }
        $group->forceFill(['paid_seats' => $paidSeats, 'guests' => $guests, 'usage_reported_at' => now()])->save();
    }

    /**
     * A workspace's owner went live (Sprint 49A, ADR-0141). Cells may only report "live", and
     * only from "ready": moving to ready needs HQ and the cell's safeguards (ADR-0139).
     */
    public function syncLive(string $cellKey, string $groupId): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        if ($group->cell?->key !== $cellKey) {
            throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can update it.');
        }
        if (! in_array($group->stage, ['ready', 'live'], true)) {
            throw new ProblemException(409, 'not-ready', 'Not ready', 'Only a workspace HQ marked ready can go live.');
        }
        if ($group->stage !== 'live') {
            $group->forceFill(['stage' => 'live', 'went_live_at' => now()])->save();
        }
    }

    /**
     * Adds or removes people (email addresses or cell numbers) for the
     * workspace finder. Only hashes are stored.
     *
     * @param  list<string>  $add
     * @param  list<string>  $remove
     */
    public function syncPeople(string $cellKey, string $groupId, array $add, array $remove): void
    {
        $group = DirectoryGroup::query()->with('cell')->findOrFail($groupId);
        if ($group->cell?->key !== $cellKey) {
            throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can update it.');
        }

        foreach ($add as $identifier) {
            $hash = $this->hasher->hash($identifier);
            if ($hash !== null) {
                FinderEntry::query()->firstOrCreate(['identifier_hash' => $hash, 'group_id' => $groupId]);
            }
        }

        $removeHashes = array_values(array_filter(array_map($this->hasher->hash(...), $remove)));
        if ($removeHashes !== []) {
            FinderEntry::query()->where('group_id', $groupId)->whereIn('identifier_hash', $removeHashes)->delete();
        }
    }
}
