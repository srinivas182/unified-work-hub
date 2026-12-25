<?php

declare(strict_types=1);

namespace App\Modules\Stock\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Stock\Contracts\JobMaterials;
use App\Modules\Stock\Events\StockChanged;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\Location;
use App\Modules\Stock\Models\Movement;
use App\Modules\Stock\Permissions;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Parts used on a job (Sprint 40C, ADR-0114): taken off the van (or store)
 * at average cost, costed to the job, and checked for reorder like any other
 * movement. Given back if not used. Safe to send twice from a phone that was
 * offline (the phone's reference).
 */
final readonly class JobParts implements JobMaterials
{
    public function __construct(private Jobs $jobs, private StockAccess $access, private StockLedger $ledger, private Catalogue $catalogue, private Reorders $reorders, private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public function forJob(string $jobId): array
    {
        $job = $this->job($jobId);
        $this->access->assertSee($job->companyId);
        $moves = Movement::query()->where('company_id', $job->companyId)->where('job_id', $job->id)->whereIn('kind', ['used', 'returned'])->get();
        $items = Item::query()->whereIn('id', $moves->pluck('item_id')->unique())->get()->keyBy('id');
        $lines = [];
        foreach ($moves->groupBy('item_id') as $itemId => $group) {
            $item = $items[$itemId] ?? null;
            $used = -(int) $group->sum('quantity_milli');
            if ($item instanceof Item && $used !== 0) {
                $lines[] = ['item_id' => $item->id, 'name' => $item->name, 'sku' => $item->sku, 'unit' => $item->unit, 'used_milli' => $used,
                    'value_minor' => -(int) $group->sum('value_minor'), 'last_at' => $group->max('occurred_at')?->toIso8601String()];
            }
        }
        usort($lines, fn (array $a, array $b): int => strcmp((string) $b['last_at'], (string) $a['last_at']));
        $mine = $this->myPlace($job->companyId);

        return ['job_id' => $job->id, 'company_id' => $job->companyId, 'lines' => $lines, 'total_minor' => array_sum(array_column($lines, 'value_minor')),
            'my_place' => $mine !== null ? ['id' => $mine->id, 'name' => $mine->name, 'kind' => $mine->kind] : null,
            'places' => array_values(Location::query()->where('company_id', $job->companyId)->where('archived', false)->orderBy('name')->get()
                ->map(fn (Location $l): array => ['id' => $l->id, 'name' => $l->name, 'kind' => $l->kind])->all()),
            'can_use' => $this->access->can(Permissions::USE, $job->companyId)];
    }

    /**
     * Uses parts on the job from a place (the person's own van if not said).
     *
     * @param  list<array{item_id: string, quantity_milli: int}>  $lines
     * @return array<string, mixed>
     */
    public function use(string $jobId, ?string $locationId, array $lines, ?string $clientRef): array
    {
        return $this->post($jobId, $locationId, $lines, $clientRef, 'used');
    }

    /**
     * Gives back parts the job didn't need, into a place; never more than the job used.
     *
     * @param  list<array{item_id: string, quantity_milli: int}>  $lines
     * @return array<string, mixed>
     */
    public function giveBack(string $jobId, ?string $locationId, array $lines, ?string $clientRef): array
    {
        return $this->post($jobId, $locationId, $lines, $clientRef, 'returned');
    }

    public function forJobs(array $jobIds): array
    {
        if ($jobIds === []) {
            return [];
        }

        return Movement::query()->whereIn('job_id', $jobIds)->whereIn('kind', ['used', 'returned'])
            ->groupBy('job_id')->selectRaw('job_id, -sum(value_minor) as cost')->pluck('cost', 'job_id')
            ->map(fn ($v): int => (int) $v)->all();
    }

    /** The van the person drives, else where deliveries arrive. */
    public function myPlace(string $companyId): ?Location
    {
        $me = $this->access->userIdOrNull();

        return ($me !== null ? Location::query()->where('company_id', $companyId)->where('archived', false)->where('holder_id', $me)->orderByRaw("kind = 'van' desc")->first() : null)
            ?? $this->reorders->receivingPlace($companyId);
    }

    /**
     * @param  list<array{item_id: string, quantity_milli: int}>  $lines
     * @return array<string, mixed>
     */
    private function post(string $jobId, ?string $locationId, array $lines, ?string $clientRef, string $kind): array
    {
        $job = $this->job($jobId);
        $this->access->assert(Permissions::USE, $job->companyId, 'You can’t use parts on jobs in this company.');
        if ($clientRef !== null && Movement::query()->where('company_id', $job->companyId)->where('client_ref', $clientRef)->exists()) {
            return $this->forJob($job->id); // already received from this phone
        }
        $place = $locationId !== null ? $this->catalogue->location($locationId, $job->companyId) : ($this->myPlace($job->companyId)
            ?? throw new ProblemException(422, 'validation', 'Some details need fixing', 'Add a store or van in Stock first.', ['errors' => ['location_id' => ['Choose where the parts come from.']]]));
        $ids = array_values(array_unique(array_column($lines, 'item_id')));
        $items = Item::query()->where('company_id', $job->companyId)->whereIn('id', $ids)->get()->keyBy('id');
        if ($ids === [] || $items->count() !== count($ids)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Some parts aren’t in this company’s stock.', ['errors' => ['lines' => ['Some parts aren’t in this company’s stock.']]]);
        }

        $value = DB::transaction(function () use ($lines, $items, $place, $job, $kind, $clientRef): int {
            $value = 0;
            foreach ($lines as $l) {
                if ($l['quantity_milli'] <= 0) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', 'Quantities must be more than nothing.', ['errors' => ['lines' => ['Quantities must be more than nothing.']]]);
                }
                $item = $items[$l['item_id']];
                if ($kind === 'returned') {
                    Item::query()->whereKey($item->id)->lockForUpdate()->first(); // one give-back at a time for this item
                    $used = -(int) Movement::query()->where('job_id', $job->id)->where('item_id', $item->id)->whereIn('kind', ['used', 'returned'])->sum('quantity_milli');
                    if ($l['quantity_milli'] > $used) {
                        throw new ProblemException(422, 'validation', 'Some details need fixing', "Only {$this->qty($used)} {$item->unit} of {$item->name} was used on this job.", ['errors' => ['lines' => ['More than was used on this job.']]]);
                    }
                }
                $m = $this->ledger->post($item, $place->id, $kind, $kind === 'used' ? -$l['quantity_milli'] : $l['quantity_milli'], null,
                    ['job_id' => $job->id, 'client_ref' => $clientRef], "{$job->reference} {$job->title}", $this->access->userId());
                $value += abs($m->value_minor);
            }

            return $value;
        });
        $this->audit->record($kind === 'used' ? 'stock.parts.used' : 'stock.parts.returned', 'job', $job->id, $job->companyId,
            ['after' => ['place' => $place->name, 'lines' => count($lines), 'value_minor' => $value]]);
        StockChanged::dispatch($place->group_id, $job->companyId, $ids);

        return $this->forJob($job->id);
    }

    private function job(string $jobId): JobRef
    {
        return $this->jobs->find($jobId) ?? throw new ProblemException(404, 'not_found', 'Not found', 'That job isn’t there, or you can’t see it.');
    }

    private function qty(int $milli): string
    {
        return rtrim(rtrim(number_format($milli / 1000, 3, '.', ''), '0'), '.');
    }
}
