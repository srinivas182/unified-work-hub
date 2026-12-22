<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Workflows\Engine\Conditions;
use App\Modules\Workflows\Engine\Definition;
use App\Modules\Workflows\Engine\DryEffects;
use App\Modules\Workflows\Engine\Engine;
use App\Modules\Workflows\Engine\LockedSteps;
use App\Modules\Workflows\Models\Version;
use App\Modules\Workflows\Models\Workflow;
use App\Modules\Workflows\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/** Creating, changing (as a draft), testing and switching workflows on. */
final readonly class Workflows
{
    public function __construct(private WorkflowAccess $access, private AuditTrail $audit, private Engine $engine, private Organisations $organisations) {}

    /** @param array<string, mixed>|null $definition */
    public function create(?string $companyId, string $name, ?string $description, ?string $templateKey, ?array $definition): Workflow
    {
        $this->access->assert(Permissions::MANAGE, $companyId, $companyId === null ? 'Only group admins can make workflows for every company.' : 'You can’t make workflows for this company.');
        if ($templateKey !== null) {
            $template = Templates::all()[$templateKey] ?? throw new ProblemException(422, 'bad-template', 'Unknown starter', 'That starter workflow doesn’t exist.');
            $definition = $template['definition'];
            $description ??= $template['description'];
        }
        $definition ??= ['steps' => [['id' => 'start', 'type' => 'trigger', 'event' => 'job.created', 'conditions' => [], 'next' => null]]];
        Definition::from($definition);

        return DB::transaction(function () use ($companyId, $name, $description, $templateKey, $definition): Workflow {
            $workflow = Workflow::create(['company_id' => $companyId, 'name' => $name, 'description' => $description, 'status' => 'draft', 'template_key' => $templateKey, 'created_by' => $this->access->me()]);
            Version::create(['company_id' => $companyId, 'workflow_id' => $workflow->id, 'definition' => $definition, 'edited_by' => $this->access->me()]);
            $this->audit->record('workflows.workflow.created', 'workflow', $workflow->id, $companyId, ['after' => ['name' => $name]]);

            return $workflow;
        });
    }

    public function draft(Workflow $workflow): Version
    {
        $draft = Version::query()->where('workflow_id', $workflow->id)->whereNull('published_at')->first();
        if ($draft !== null) {
            return $draft;
        }
        // Start a new draft from what's switched on now.
        $active = $workflow->active_version_id !== null ? Version::query()->find($workflow->active_version_id) : null;

        return Version::create(['company_id' => $workflow->company_id, 'workflow_id' => $workflow->id, 'definition' => $active->definition ?? ['steps' => []], 'edited_by' => $this->access->me()]);
    }

    /** @param array<string, mixed> $definition */
    public function saveDraft(Workflow $workflow, array $definition, ?string $name, ?string $description): Version
    {
        $this->access->assert(Permissions::MANAGE, $workflow->company_id, 'You can’t change this workflow.');
        Definition::from($definition);
        $draft = $this->draft($workflow);
        LockedSteps::check($draft->definition, $definition, $this->access->can(Permissions::MANAGE, null));
        $draft->fill(['definition' => $definition, 'edited_by' => $this->access->me()])->save();
        if ($name !== null || $description !== null) {
            $workflow->fill(array_filter(['name' => $name, 'description' => $description], fn (?string $v): bool => $v !== null))->save();
        }

        return $draft;
    }

    /** Switches the draft on as the next version. Running work stays on the version it started with. */
    public function publish(Workflow $workflow, ?string $notes): Version
    {
        $this->access->assert(Permissions::PUBLISH, $workflow->company_id, 'Only admins can switch workflows on. You can change the draft and ask an admin.');
        $draft = Version::query()->where('workflow_id', $workflow->id)->whereNull('published_at')->first()
            ?? throw new ProblemException(409, 'no-draft', 'Nothing new to switch on', 'There are no changes since the version that’s on.');
        $def = Definition::from($draft->definition);
        foreach ($def->steps as $step) {
            if (($step['type'] ?? '') === 'handover' && is_string($step['to_company'] ?? null)) {
                if (! array_key_exists($step['to_company'], $this->organisations->currentGroup()->companies ?? [])) {
                    throw new ProblemException(422, 'invalid-workflow', 'The workflow needs fixing', 'A handover goes to a company that isn’t in this group.');
                }
                $this->access->assert(Permissions::PUBLISH, $step['to_company'], 'A handover sends work to a company where you can’t switch workflows on. Ask a group admin.');
            }
        }

        return DB::transaction(function () use ($workflow, $draft, $notes): Version {
            $number = (int) Version::query()->where('workflow_id', $workflow->id)->max('number') + 1;
            $draft->fill(['number' => $number, 'notes' => $notes, 'published_by' => $this->access->me(), 'published_at' => now()])->save();
            $workflow->fill(['active_version_id' => $draft->id, 'status' => 'on'])->save();
            $this->audit->record('workflows.workflow.published', 'workflow', $workflow->id, $workflow->company_id, ['after' => ['version' => $number]]);

            return $draft;
        });
    }

    /**
     * A draft from someone's own words (typed or a voice note). New workflow, or a change
     * to an existing one's draft. Never switched on: it opens in the builder to check.
     *
     * @return array{workflow: Workflow, transcript: string}
     */
    public function draftFromWords(Drafter $drafter, string $words, ?string $companyId, ?Workflow $workflow, string $source): array
    {
        if (trim($words) === '') {
            throw new ProblemException(422, 'empty', 'Nothing to work with', 'We couldn’t hear or read anything. Please try again.');
        }
        $companyId = $workflow !== null ? $workflow->company_id : $companyId;
        $this->access->assert(Permissions::MANAGE, $companyId, 'You can’t make workflows here.');
        $current = $workflow !== null ? $this->draft($workflow)->definition : null;
        $result = $drafter->draft($words, $companyId ?? array_key_first($this->organisations->currentGroup()->companies ?? []), $current);
        if ($workflow === null) {
            $workflow = $this->create($companyId, $result['name'], 'Drafted from '.$source.'. Check every step before switching it on.', null, $result['definition']);
        } else {
            $this->saveDraft($workflow, $result['definition'], null, null);
        }
        $draft = $this->draft($workflow);
        $draft->fill(['notes' => mb_substr('Drafted from '.$source.': “'.trim($words).'”', 0, 500)])->save();

        return ['workflow' => $workflow, 'transcript' => trim($words)];
    }

    /** Copies an earlier version into the draft, to switch it on again after checking. */
    public function restore(Workflow $workflow, int $number): Version
    {
        $old = Version::query()->where('workflow_id', $workflow->id)->where('number', $number)->first()
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That version doesn’t exist.');
        $draft = $this->saveDraft($workflow, $old->definition, null, null);
        $this->audit->record('workflows.workflow.restored', 'workflow', $workflow->id, $workflow->company_id, ['after' => ['from_version' => $number]]);

        return $draft;
    }

    public function switchOff(Workflow $workflow): Workflow
    {
        $this->access->assert(Permissions::PUBLISH, $workflow->company_id, 'Only admins can switch workflows off.');
        $workflow->fill(['status' => 'off'])->save();
        $this->audit->record('workflows.workflow.switched_off', 'workflow', $workflow->id, $workflow->company_id, []);

        return $workflow;
    }

    public function switchOn(Workflow $workflow): Workflow
    {
        $this->access->assert(Permissions::PUBLISH, $workflow->company_id, 'Only admins can switch workflows on.');
        if ($workflow->active_version_id === null) {
            throw new ProblemException(409, 'no-version', 'Nothing to switch on', 'Switch the draft on first.');
        }
        $workflow->fill(['status' => 'on'])->save();

        return $workflow;
    }

    /**
     * A test run with a sample job: nothing is created or sent. Returns whether the
     * trigger would start it and what each step would do.
     *
     * @param  array<string, mixed>  $sample  job: {title, priority, status, custom: {...}}, event: {...}, assume: {approval, still_open}
     * @return array{starts: bool, status: string, trace: list<array{step_id: string, type: string, outcome: string, summary: string}>}
     */
    public function test(Workflow $workflow, Version $version, array $sample): array
    {
        $this->access->assert(Permissions::MANAGE, $workflow->company_id, 'You can’t test this workflow.');
        $def = Definition::from($version->definition);
        $companyId = $workflow->company_id ?? (is_string($sample['company_id'] ?? null) ? $sample['company_id'] : array_key_first($this->organisations->currentGroup()->companies ?? []));
        $job = ['id' => 'test', 'reference' => 'TEST-1', 'company_id' => $companyId, 'status' => 'to-do', 'status_name' => 'To do', 'status_category' => 'open',
            'priority' => 'normal', 'title' => 'Sample job', 'type' => 'job', 'owner_id' => null, 'owner' => null, 'source' => null, 'custom' => []];
        foreach (['title', 'priority', 'status', 'status_name', 'source', 'type', 'owner_id'] as $k) {
            if (isset($sample['job'][$k]) && is_scalar($sample['job'][$k])) {
                $job[$k] = (string) $sample['job'][$k];
            }
        }
        if (isset($sample['job']['custom']) && is_array($sample['job']['custom'])) {
            $job['custom'] = $sample['job']['custom'];
        }
        $event = is_array($sample['event'] ?? null) ? $sample['event'] : [];
        $facts = $this->engine->facts('test', $event, $job);
        $trigger = $def->trigger();
        if (! Conditions::match((array) ($trigger['conditions'] ?? []), $facts)) {
            return ['starts' => false, 'status' => 'not_started', 'trace' => [['step_id' => $def->start, 'type' => 'trigger', 'outcome' => 'no', 'summary' => 'This sample wouldn’t start the workflow: the trigger’s conditions don’t match.']]];
        }
        $result = $this->engine->advance($def, $def->start, $facts, new DryEffects(is_array($sample['assume'] ?? null) ? $sample['assume'] : []));

        return ['starts' => true, 'status' => $result['status'], 'trace' => $result['trace']];
    }
}
