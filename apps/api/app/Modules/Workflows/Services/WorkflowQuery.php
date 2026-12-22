<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Work\Contracts\Jobs;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\Version;
use App\Modules\Workflows\Models\Workflow;
use App\Support\Http\ProblemException;
use Illuminate\Support\Collection;

/** Reading workflows, versions and runs for the screens. */
final readonly class WorkflowQuery
{
    public function __construct(private WorkflowAccess $access, private Jobs $jobs) {}

    /** @return Collection<int, Workflow> */
    public function list(): Collection
    {
        return $this->access->visible(Workflow::query())->orderByRaw("status = 'on' desc")->orderBy('name')->get();
    }

    /**
     * @param  Collection<int, Workflow>  $workflows
     * @return array<string, Version> by id
     */
    public function activeVersions(Collection $workflows): array
    {
        return Version::query()->whereIn('id', $workflows->pluck('active_version_id')->filter()->all())->get()->keyBy('id')->all();
    }

    /** @return Collection<int, Version> */
    public function versions(Workflow $workflow): Collection
    {
        return Version::query()->where('workflow_id', $workflow->id)->get();
    }

    public function version(Workflow $workflow, string $which): Version
    {
        $q = Version::query()->where('workflow_id', $workflow->id);
        $version = match (true) {
            $which === 'draft' => $q->whereNull('published_at')->first(),
            $which === 'active' => $workflow->active_version_id !== null ? $q->whereKey($workflow->active_version_id)->first() : null,
            ctype_digit($which) => $q->where('number', (int) $which)->first(),
            default => null,
        };

        return $version ?? throw new ProblemException(404, 'not-found', 'Not found', 'That version doesn’t exist.');
    }

    /** @return Collection<int, Run> */
    public function runs(Workflow $workflow): Collection
    {
        return Run::query()->where('workflow_id', $workflow->id)->with('steps')->latest()->limit(50)->get();
    }

    /** @return Collection<int, Run> runs on a job the person can see */
    public function runsForJob(string $jobId): Collection
    {
        if ($this->jobs->find($jobId) === null) {
            throw new ProblemException(404, 'not-found', 'Not found', 'That job doesn’t exist or you can’t see it.');
        }

        return Run::query()->where('job_id', $jobId)->with('steps')->latest()->get();
    }

    /**
     * @param  Collection<int, Run>  $runs
     * @return array<string, array{name: string, number: int|null}>
     */
    public function labels(Collection $runs): array
    {
        $workflows = Workflow::query()->whereIn('id', $runs->pluck('workflow_id')->unique()->all())->pluck('name', 'id')->all();
        $numbers = Version::query()->whereIn('id', $runs->pluck('version_id')->unique()->all())->pluck('number', 'id')->all();
        $out = [];
        foreach ($runs as $r) {
            $out[$r->id] = ['name' => (string) ($workflows[$r->workflow_id] ?? ''), 'number' => isset($numbers[$r->version_id]) ? (int) $numbers[$r->version_id] : null];
        }

        return $out;
    }
}
