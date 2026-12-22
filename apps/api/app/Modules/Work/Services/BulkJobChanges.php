<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;

/**
 * Change many jobs at once from the list (Sprint 20B): priority, owner, due
 * date, or move them to To do / In progress / Done. Each job is changed with
 * the same checks as one at a time; jobs a person may not change are
 * skipped and reported, not failed.
 */
final readonly class BulkJobChanges
{
    public const MAX = 100;

    public function __construct(private JobService $jobs, private JobAccess $access) {}

    /**
     * @param  list<string>  $ids
     * @param  array{priority?: string, owner_id?: string|null, due_at?: string|null, category?: string}  $changes
     * @return array{changed: int, skipped: list<array{id: string, reference: string|null, reason: string}>}
     */
    public function apply(array $ids, array $changes): array
    {
        if ($changes === []) {
            throw new ProblemException(422, 'nothing-to-change', 'Nothing to change', 'Choose what to change for the selected jobs.');
        }
        $jobs = $this->access->visible(Job::query())->with('type')->whereIn('id', array_slice(array_values(array_unique($ids)), 0, self::MAX))->get();
        $changed = 0;
        $skipped = [];
        foreach ($jobs as $job) {
            try {
                $this->jobs->update($job, $this->input($job, $changes));
                $changed++;
            } catch (ProblemException $e) {
                $skipped[] = ['id' => $job->id, 'reference' => $job->reference, 'reason' => $e->detail];
            }
        }
        foreach (array_diff($ids, $jobs->modelKeys()) as $missing) {
            $skipped[] = ['id' => (string) $missing, 'reference' => null, 'reason' => 'This job doesn’t exist or you can’t see it.'];
        }

        return ['changed' => $changed, 'skipped' => $skipped];
    }

    /** @param array{priority?: string, owner_id?: string|null, due_at?: string|null, category?: string} $changes */
    private function input(Job $job, array $changes): JobInput
    {
        $status = null;
        if (isset($changes['category'])) {
            // Each job's own first status in that column (types have their own statuses).
            $status = collect($job->type->statuses ?? [])->firstWhere('category', $changes['category'])['key'] ?? null;
            if ($status === null) {
                throw new ProblemException(422, 'no-status', 'Can’t move it', 'This job’s form has no status for that column.');
            }
        }

        return new JobInput(
            priority: $changes['priority'] ?? null,
            status: $status,
            ownerSet: array_key_exists('owner_id', $changes),
            ownerId: $changes['owner_id'] ?? null,
            dueSet: array_key_exists('due_at', $changes),
            dueAt: isset($changes['due_at']) ? Carbon::parse($changes['due_at']) : null,
        );
    }
}
