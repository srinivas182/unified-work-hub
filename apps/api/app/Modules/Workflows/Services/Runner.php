<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Services;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Workflows\Engine\Conditions;
use App\Modules\Workflows\Engine\Definition;
use App\Modules\Workflows\Engine\Engine;
use App\Modules\Workflows\Engine\LiveEffects;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Models\RunStep;
use App\Modules\Workflows\Models\Version;
use App\Modules\Workflows\Models\Wakeup;
use App\Modules\Workflows\Models\Workflow;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Starts runs when their trigger happens and moves waiting runs on. Each run
 * stays on the version it started with, whatever is published later. Runs act
 * as the workflow (no personal permission checks), inside the whole group's
 * context, so a handover to another company works. Jobs that workflows create
 * themselves don't start workflows (no loops).
 */
final class Runner
{
    private static int $depth = 0;

    public function __construct(
        private readonly Engine $engine,
        private readonly Jobs $jobs,
        private readonly ApprovalRequests $approvals,
        private readonly ClientMessages $client,
        private readonly People $people,
        private readonly Organisations $organisations,
        private readonly TenantContextManager $tenancy,
    ) {}

    /** @param array<string, mixed> $event */
    public function trigger(string $eventName, string $groupId, string $companyId, string $jobId, array $event): void
    {
        // Belt and braces against one workflow's actions starting another, forever.
        if (self::$depth >= 3) {
            return;
        }
        self::$depth++;
        try {
            $this->triggerNow($eventName, $groupId, $companyId, $jobId, $event);
        } finally {
            self::$depth--;
        }
    }

    /** @param array<string, mixed> $event */
    private function triggerNow(string $eventName, string $groupId, string $companyId, string $jobId, array $event): void
    {
        $this->asGroup($groupId, function () use ($eventName, $companyId, $jobId, $event): void {
            $job = $this->jobs->brief($jobId);
            if ($job === null || $job->sourceModule === 'workflows') {
                return;
            }
            $workflows = Workflow::query()->where('status', 'on')->whereNotNull('active_version_id')
                ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))->get();
            foreach ($workflows as $workflow) {
                $version = Version::query()->find($workflow->active_version_id);
                if ($version === null) {
                    continue;
                }
                $def = Definition::from($version->definition);
                $trigger = $def->trigger();
                if ($trigger['event'] !== $eventName) {
                    continue;
                }
                $facts = $this->engine->facts($jobId, $event);
                if (! Conditions::match((array) ($trigger['conditions'] ?? []), $facts)) {
                    continue;
                }
                $run = Run::create([
                    'company_id' => $companyId, 'workflow_id' => $workflow->id, 'version_id' => $version->id, 'job_id' => $jobId,
                    'status' => 'running', 'current_step' => $def->start, 'context' => $event, 'started_by' => $this->tenancy->current()?->userId,
                ]);
                $this->go($run, $workflow, $version, $def, $def->start, null);
            }
        });
    }

    /**
     * Something happened in another module (R4): an invoice was issued, leave was asked for,
     * a deal was won. Workflows whose trigger and conditions match get a small job of their
     * own, named after what happened, so their tasks, approvals and messages work as usual.
     * Nothing is created when no workflow matches.
     *
     * @param  array<string, mixed>  $event  what happened, as event.* facts (amounts in rand)
     */
    public function triggerFromModule(string $eventName, string $groupId, string $companyId, array $event, string $title, string $sourceId): void
    {
        if (self::$depth >= 3) {
            return;
        }
        self::$depth++;
        try {
            $this->asGroup($groupId, function () use ($eventName, $companyId, $event, $title, $sourceId): void {
                $matching = [];
                $workflows = Workflow::query()->where('status', 'on')->whereNotNull('active_version_id')
                    ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))->get();
                foreach ($workflows as $workflow) {
                    $version = Version::query()->find($workflow->active_version_id);
                    if ($version === null) {
                        continue;
                    }
                    $def = Definition::from($version->definition);
                    $trigger = $def->trigger();
                    if ($trigger['event'] !== $eventName || ! Conditions::match((array) ($trigger['conditions'] ?? []), $this->engine->facts('', $event, []))) {
                        continue;
                    }
                    $matching[] = [$workflow, $version, $def];
                }
                if ($matching === []) {
                    return;
                }
                // One small job for what happened, shared by every workflow it starts.
                $job = $this->jobs->createForWorkflow($companyId, mb_substr($title, 0, 200), null, null, null, 'workflows', $sourceId, mb_substr($title, 0, 120));
                foreach ($matching as [$workflow, $version, $def]) {
                    $run = Run::create([
                        'company_id' => $companyId, 'workflow_id' => $workflow->id, 'version_id' => $version->id, 'job_id' => $job->id,
                        'status' => 'running', 'current_step' => $def->start, 'context' => $event, 'started_by' => $this->tenancy->current()?->userId,
                    ]);
                    $this->go($run, $workflow, $version, $def, $def->start, null);
                }
            });
        } finally {
            self::$depth--;
        }
    }

    /** The thing a run waited for has happened: approval answered, task done, timer fired. */
    public function resume(string $groupId, string $kind, ?string $ref, string $outcome, ?string $runId = null): void
    {
        $this->asGroup($groupId, function () use ($kind, $ref, $outcome, $runId): void {
            $runs = Run::query()->where('status', 'waiting')->where('waiting_kind', $kind)
                ->when($ref !== null, fn ($q) => $q->where('waiting_ref', $ref))->when($runId !== null, fn ($q) => $q->whereKey($runId))->get();
            foreach ($runs as $run) {
                $workflow = Workflow::query()->find($run->workflow_id);
                $version = Version::query()->find($run->version_id);
                $step = $run->current_step;
                if ($workflow === null || $version === null || $step === null) {
                    continue;
                }
                $run->fill(['status' => 'running', 'waiting_kind' => null, 'waiting_ref' => null])->save();
                Wakeup::query()->whereKey($run->id)->delete();
                $this->go($run, $workflow, $version, Definition::from($version->definition), $step, ['step' => $step, 'outcome' => $outcome]);
            }
        });
    }

    /** @param array{step: string, outcome: string}|null $resume */
    private function go(Run $run, Workflow $workflow, Version $version, Definition $def, string $from, ?array $resume): void
    {
        $fx = new LiveEffects($run, $workflow->name, $run->started_by ?? $version->published_by ?? '', $this->jobs, $this->approvals, $this->client, $this->people, $this->organisations);
        try {
            $result = $this->engine->advance($def, $from, $this->engine->facts($run->job_id, $run->context), $fx, $resume);
        } catch (\Throwable $e) {
            report($e);
            $run->fill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'finished_at' => now()])->save();
            $this->log($run, $from, 'failed', 'Stopped: something went wrong on this step. An admin can see why under Workflows.');

            return;
        }
        foreach ($result['trace'] as $line) {
            $this->log($run, $line['step_id'], $line['outcome'], $line['summary']);
        }
        $waiting = $result['waiting'];
        $run->fill([
            'status' => $result['status'],
            'current_step' => $result['step'],
            'waiting_kind' => $waiting['kind'] ?? null,
            'waiting_ref' => isset($waiting['ref']) && preg_match('/^[0-9a-f-]{36}$/i', $waiting['ref']) === 1 ? $waiting['ref'] : null,
            'finished_at' => $result['status'] === 'waiting' ? null : now(),
        ])->save();
        if (($waiting['kind'] ?? null) === 'timer' && isset($waiting['at'])) {
            Wakeup::query()->updateOrCreate(['run_id' => $run->id], ['group_id' => $run->group_id, 'wake_at' => $waiting['at']]);
        }
    }

    private function log(Run $run, string $stepId, string $outcome, string $summary): void
    {
        $type = '';
        $version = Version::query()->find($run->version_id);
        if ($version !== null) {
            foreach ((array) ($version->definition['steps'] ?? []) as $s) {
                if (is_array($s) && ($s['id'] ?? null) === $stepId) {
                    $type = (string) ($s['type'] ?? '');
                }
            }
        }
        RunStep::create(['company_id' => $run->company_id, 'run_id' => $run->id, 'step_id' => $stepId, 'type' => $type, 'outcome' => $outcome, 'summary' => mb_substr($summary, 0, 500), 'at' => now()]);
    }

    private function asGroup(string $groupId, \Closure $work): void
    {
        $user = $this->tenancy->current()?->userId;
        $companies = $this->tenancy->run(new TenantContext($groupId), fn (): array => $this->organisations->companyIds());
        $this->tenancy->run(new TenantContext($groupId, $companies, $user), function () use ($work): bool {
            $work();

            return true;
        });
    }
}
