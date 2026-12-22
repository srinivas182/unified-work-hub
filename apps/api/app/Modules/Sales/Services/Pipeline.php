<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Sales\Models\Deal;
use App\Modules\Sales\Models\Stage;
use App\Modules\Sales\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A company's sales stages (Sprint 21C). Every company starts with a board
 * that works on day one; owners rename, add, reorder and set follow-ups.
 * There is always one "won" and one "lost" stage, at the end.
 */
final readonly class Pipeline
{
    /** @var list<array{name: string, kind: string, probability: int, stuck_after_days: int|null, remind_after_days: int|null}> */
    public const STARTER = [
        ['name' => 'New enquiry', 'kind' => 'open', 'probability' => 10, 'stuck_after_days' => 3, 'remind_after_days' => 1],
        ['name' => 'Visit or call booked', 'kind' => 'open', 'probability' => 25, 'stuck_after_days' => 7, 'remind_after_days' => null],
        ['name' => 'Quote sent', 'kind' => 'open', 'probability' => 50, 'stuck_after_days' => 7, 'remind_after_days' => 3],
        ['name' => 'Deciding', 'kind' => 'open', 'probability' => 75, 'stuck_after_days' => 14, 'remind_after_days' => 5],
        ['name' => 'Won', 'kind' => 'won', 'probability' => 100, 'stuck_after_days' => null, 'remind_after_days' => null],
        ['name' => 'Lost', 'kind' => 'lost', 'probability' => 0, 'stuck_after_days' => null, 'remind_after_days' => null],
    ];

    public function __construct(private SalesAccess $access, private AuditTrail $audit) {}

    /** @return Collection<int, Stage> */
    public function stages(string $companyId): Collection
    {
        $stages = Stage::query()->where('company_id', $companyId)->orderBy('position')->get();
        if ($stages->isNotEmpty()) {
            return $stages;
        }
        DB::transaction(function () use ($companyId): void {
            foreach (self::STARTER as $i => $s) {
                Stage::query()->create($s + ['company_id' => $companyId, 'position' => $i]);
            }
        });

        return Stage::query()->where('company_id', $companyId)->orderBy('position')->get();
    }

    /**
     * Replaces the open stages (in order); won and lost stay at the end.
     * A stage that has deals can't be removed until they move.
     *
     * @param  list<array{id: string|null, name: string, probability: int, stuck_after_days: int|null, remind_after_days: int|null}>  $open
     * @return Collection<int, Stage>
     */
    public function save(string $companyId, array $open): Collection
    {
        $this->access->assert(Permissions::PIPELINE, $companyId, 'You can’t change the sales stages for this company.');
        if ($open === [] || count($open) > 12) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Keep between 1 and 12 stages before Won and Lost.');
        }
        $existing = $this->stages($companyId)->keyBy('id');
        DB::transaction(function () use ($companyId, $open, $existing): void {
            $kept = [];
            foreach ($open as $i => $s) {
                $stage = $s['id'] !== null ? $existing->get($s['id']) : null;
                if ($s['id'] !== null && ($stage === null || $stage->kind !== 'open')) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', 'That stage isn’t on this board.');
                }
                $stage ??= new Stage(['company_id' => $companyId, 'kind' => 'open']);
                $stage->fill(['name' => $s['name'], 'position' => $i, 'probability' => $s['probability'], 'stuck_after_days' => $s['stuck_after_days'], 'remind_after_days' => $s['remind_after_days']])->save();
                $kept[] = $stage->id;
            }
            foreach ($existing->where('kind', 'open') as $stage) {
                if (! in_array($stage->id, $kept, true)) {
                    if (Deal::query()->where('stage_id', $stage->id)->where('status', 'open')->exists()) {
                        throw new ProblemException(422, 'stage-has-deals', 'Move the deals first', "“{$stage->name}” still has deals. Move them to another stage first.");
                    }
                    Deal::query()->where('stage_id', $stage->id)->update(['stage_id' => $kept[0]]);
                    $stage->delete();
                }
            }
            $position = count($open);
            foreach ($existing->whereIn('kind', ['won', 'lost'])->sortBy(fn (Stage $s): int => $s->kind === 'won' ? 0 : 1) as $closing) {
                $closing->forceFill(['position' => $position++])->save();
            }
            $this->audit->record('sales.pipeline.updated', 'sales_pipeline', $companyId, $companyId, ['after' => ['stages' => array_column($open, 'name')]]);
        });

        return Stage::query()->where('company_id', $companyId)->orderBy('position')->get();
    }

    /** @return array<string, mixed> */
    public static function present(Stage $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'position' => $s->position, 'kind' => $s->kind, 'probability' => $s->probability,
            'stuck_after_days' => $s->stuck_after_days, 'remind_after_days' => $s->remind_after_days];
    }
}
