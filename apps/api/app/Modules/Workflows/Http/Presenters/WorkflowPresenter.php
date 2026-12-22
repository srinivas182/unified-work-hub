<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Http\Presenters;

use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Workflows\Engine\Definition;
use App\Modules\Workflows\Engine\Describer;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\RunStep;
use App\Modules\Workflows\Models\Suggestion;
use App\Modules\Workflows\Models\Version;
use App\Modules\Workflows\Models\Workflow;

final readonly class WorkflowPresenter
{
    public function __construct(private People $people, private Organisations $organisations) {}

    /** @return array<string, mixed> */
    public function suggestion(Suggestion $s): array
    {
        $names = $this->people->names(array_values(array_filter([$s->suggested_by, $s->decided_by])));

        return [
            'id' => $s->id, 'note' => $s->note, 'status' => $s->status, 'definition' => $s->definition,
            'suggested_by' => $names[$s->suggested_by] ?? null, 'decided_by' => $s->decided_by !== null ? ($names[$s->decided_by] ?? null) : null,
            'reply' => $s->reply, 'created_at' => $s->created_at->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, string>  $companies
     * @return array<string, mixed>
     */
    public function summary(Workflow $w, ?Version $active = null, array $companies = []): array
    {
        $describe = null;
        if ($active !== null) {
            try {
                $describe = Describer::summary(Definition::from($active->definition), $companies);
            } catch (\Throwable) {
                $describe = null;
            }
        }

        return [
            'summary' => $describe,
            'id' => $w->id, 'company_id' => $w->company_id, 'name' => $w->name, 'description' => $w->description, 'status' => $w->status,
            'version' => $active?->number, 'template_key' => $w->template_key, 'updated_at' => $w->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  iterable<Version>  $versions
     * @return array<string, mixed>
     */
    public function detail(Workflow $w, iterable $versions): array
    {
        $versions = collect($versions);
        $names = $this->people->names(array_values(array_unique(array_filter($versions->flatMap(fn (Version $v): array => [$v->published_by, $v->edited_by])->all()))));
        $active = $versions->firstWhere('id', $w->active_version_id);
        $draft = $versions->first(fn (Version $v): bool => $v->published_at === null);

        $companies = $this->organisations->currentGroup()->companies ?? [];
        $draftSummary = null;
        if ($draft !== null) {
            try {
                $draftSummary = Describer::summary(Definition::from($draft->definition), $companies);
            } catch (\Throwable) {
                $draftSummary = null;
            }
        }

        return $this->summary($w, $active, $companies) + [
            'draft_summary' => $draftSummary,
            'active' => $active !== null ? $this->version($active, $names) : null,
            'draft' => $draft !== null ? $this->version($draft, $names) : null,
            'versions' => $versions->filter(fn (Version $v): bool => $v->published_at !== null)->sortByDesc('number')
                ->map(fn (Version $v): array => $this->version($v, $names, false))->values()->all(),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function version(Version $v, array $names, bool $withDefinition = true): array
    {
        return array_filter([
            'id' => $v->id, 'number' => $v->number, 'notes' => $v->notes,
            'published_by' => $v->published_by !== null ? ($names[$v->published_by] ?? null) : null,
            'published_at' => $v->published_at?->toIso8601String(),
            'edited_by' => $v->edited_by !== null ? ($names[$v->edited_by] ?? null) : null,
            'updated_at' => $v->updated_at?->toIso8601String(),
            'definition' => $withDefinition ? $v->definition : null,
        ], fn (mixed $x): bool => $x !== null || ! $withDefinition);
    }

    /** @return array<string, mixed> */
    public function run(Run $r, ?string $workflowName = null, ?int $versionNumber = null): array
    {
        return [
            'id' => $r->id, 'workflow_id' => $r->workflow_id, 'workflow' => $workflowName, 'version' => $versionNumber, 'job_id' => $r->job_id,
            'status' => $r->status, 'waiting_kind' => $r->waiting_kind, 'started_at' => $r->created_at->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
            'steps' => $r->steps->map(fn (RunStep $s): array => ['step_id' => $s->step_id, 'type' => $s->type, 'outcome' => $s->outcome, 'summary' => $s->summary, 'at' => $s->at->toIso8601String()])->values()->all(),
        ];
    }
}
