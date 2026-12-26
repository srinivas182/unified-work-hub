<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Setup;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Workflows\Engine\Definition;
use App\Modules\Workflows\Models\Version;
use App\Modules\Workflows\Models\Workflow;
use App\Support\Http\ProblemException;
use App\Support\Setup\SetupRefs;
use App\Support\Setup\SetupSection;
use Illuminate\Support\Facades\Auth;

/**
 * Copying workflows (Sprint 48A, ADR-0139). They arrive as drafts, switched off,
 * so the owner checks each one and switches it on; named people become the job's owner.
 */
final readonly class WorkflowSetupSection implements SetupSection
{
    public function __construct(private AuditTrail $audit) {}

    public function key(): string
    {
        return 'workflows';
    }

    public function label(): string
    {
        return 'Workflows (arrive switched off)';
    }

    public function export(array $refs): array
    {
        $items = [];
        $workflows = Workflow::query()->where(fn ($q) => $q->whereIn('company_id', array_keys($refs))->orWhereNull('company_id'))->orderBy('created_at')->get();
        foreach ($workflows as $w) {
            $version = $w->active_version_id !== null ? Version::query()->find($w->active_version_id)
                : Version::query()->where('workflow_id', $w->id)->orderByDesc('number')->first();
            if ($version === null) {
                continue;
            }
            $people = 0;
            $definition = SetupRefs::out((array) $version->definition, $refs, $people);
            $items[] = ['company' => $w->company_id === null ? SetupRefs::GROUP : '@company:'.$refs[$w->company_id], 'name' => $w->name,
                'description' => $w->description, 'definition' => $definition, 'people_replaced' => $people];
        }

        return $items;
    }

    public function describe(array $items): array
    {
        return array_map(fn (array $i): string => '“'.SetupRefs::text($i, 'name', 80, '?').'”, '.count((array) (((array) ($i['definition'] ?? []))['steps'] ?? [])).' steps'
            .((int) ($i['people_replaced'] ?? 0) > 0 ? ' (named people become the job’s owner: choose people before switching it on)' : ''), $items);
    }

    public function import(array $items): array
    {
        $added = $skipped = 0;
        $notes = [];
        $me = Auth::id();
        foreach ($items as $i) {
            $company = SetupRefs::owner($i);
            $name = SetupRefs::text($i, 'name', 120);
            if ($company === false || $name === null || Workflow::query()->where('company_id', $company)->where('name', $name)->exists()) {
                $skipped++;

                continue;
            }
            $definition = (array) ($i['definition'] ?? []);
            try {
                Definition::from($definition);
            } catch (ProblemException $e) {
                $notes[] = "Workflow “{$name}” wasn’t copied: ".$e->detail;
                $skipped++;

                continue;
            }
            $workflow = Workflow::create(['company_id' => $company, 'name' => $name, 'description' => SetupRefs::text($i, 'description', 500), 'status' => 'draft',
                'template_key' => null, 'created_by' => is_string($me) ? $me : null]);
            Version::create(['company_id' => $company, 'workflow_id' => $workflow->id, 'definition' => $definition, 'notes' => 'Copied from another workspace', 'edited_by' => is_string($me) ? $me : null]);
            $this->audit->record('workflows.workflow.created', 'workflow', $workflow->id, $company, ['after' => ['name' => $name, 'copied' => true]]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'notes' => $notes];
    }
}
