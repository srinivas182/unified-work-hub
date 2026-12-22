<?php

declare(strict_types=1);

namespace App\Modules\Work\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobType;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Job types and their statuses (ADR-0008: workflows are data). Every group
 * gets a ready-made "Job" type; groups and companies add their own.
 */
final readonly class JobTypes
{
    /** The type every new group starts with. */
    public const STARTER = [
        'key' => 'job',
        'name' => 'Job',
        'default_status' => 'to-do',
        'statuses' => [
            ['key' => 'to-do', 'name' => 'To do', 'category' => 'open'],
            ['key' => 'in-progress', 'name' => 'In progress', 'category' => 'active'],
            ['key' => 'waiting', 'name' => 'Waiting', 'category' => 'active'],
            ['key' => 'done', 'name' => 'Done', 'category' => 'done'],
            ['key' => 'cancelled', 'name' => 'Cancelled', 'category' => 'cancelled'],
        ],
    ];

    public function __construct(private AuditTrail $audit) {}

    /** @return Collection<int, JobType> */
    public function forCompany(string $companyId): Collection
    {
        $this->ensureStarter();

        return JobType::query()->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->orderByDesc('is_default')->orderBy('name')->get();
    }

    public function defaultFor(string $companyId): JobType
    {
        return $this->forCompany($companyId)->first() ?? throw new \LogicException('No job type.');
    }

    public function find(string $id, string $companyId): JobType
    {
        $type = JobType::query()->whereNull('archived_at')->find($id);
        if ($type === null || ($type->company_id !== null && $type->company_id !== $companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a job type for this company.',
                ['errors' => ['job_type_id' => ['Choose a job type for this company.']]]);
        }

        return $type;
    }

    /**
     * Creates or changes a type. Statuses still used by jobs can't be removed.
     *
     * @param  list<array{key: string, name: string, category: string}>  $statuses
     * @param  array<array-key, mixed>|null  $fields  null = keep the current fields
     */
    public function save(?JobType $type, ?string $companyId, string $key, string $name, array $statuses, string $defaultStatus, ?array $fields = null): JobType
    {
        $cleanFields = $fields !== null ? CustomFields::definitions($fields) : null;
        $this->validateStatuses($statuses, $defaultStatus);

        if ($type !== null) {
            $removed = array_diff(array_column($type->statuses, 'key'), array_column($statuses, 'key'));
            if ($removed !== [] && Job::query()->where('job_type_id', $type->id)->whereIn('status', $removed)->exists()) {
                throw new ProblemException(409, 'status-in-use', 'Some statuses are still in use',
                    'Move the jobs out of '.implode(', ', $removed).' before removing them.');
            }
        }

        return DB::transaction(function () use ($type, $companyId, $key, $name, $statuses, $defaultStatus, $cleanFields): JobType {
            $before = $type?->only(['name', 'statuses', 'default_status']);
            $type ??= new JobType(['company_id' => $companyId, 'key' => $key]);
            $type->fill(['name' => $name, 'statuses' => $statuses, 'default_status' => $defaultStatus] + ($cleanFields !== null ? ['fields' => $cleanFields] : []))->save();
            // Changing labels changes how existing jobs show; categories stay in step.
            foreach ($statuses as $status) {
                Job::query()->where('job_type_id', $type->id)->where('status', $status['key'])
                    ->where('status_category', '!=', $status['category'])->update(['status_category' => $status['category']]);
            }
            $this->audit->record('work.type.saved', 'job_type', $type->id, $type->company_id, ['before' => $before, 'after' => $type->only(['name', 'statuses', 'default_status'])]);

            return $type;
        });
    }

    private function ensureStarter(): void
    {
        if (JobType::query()->whereNull('company_id')->where('key', self::STARTER['key'])->exists()) {
            return;
        }
        JobType::query()->firstOrCreate(
            ['company_id' => null, 'key' => self::STARTER['key']],
            [...self::STARTER, 'is_default' => true],
        );
    }

    /** @param list<array{key: string, name: string, category: string}> $statuses */
    private function validateStatuses(array $statuses, string $default): void
    {
        $keys = array_column($statuses, 'key');
        $categories = array_column($statuses, 'category');
        $problem = match (true) {
            count($statuses) < 2 || count($statuses) > 12 => 'Use between 2 and 12 statuses.',
            count(array_unique($keys)) !== count($keys) => 'Each status needs its own name.',
            array_diff($categories, JobType::CATEGORIES) !== [] => 'Each status must be open, active, done or cancelled.',
            ! in_array('done', $categories, true) => 'Add at least one status that means the job is done.',
            ! in_array($default, $keys, true) => 'New jobs must start in one of the statuses.',
            default => null,
        };
        if ($problem !== null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', $problem, ['errors' => ['statuses' => [$problem]]]);
        }
    }
}
