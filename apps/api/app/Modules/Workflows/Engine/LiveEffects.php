<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Engine;

use App\Modules\Approvals\Contracts\ApprovalRequests;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\ClientMessages;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Workflows\Models\Run;
use App\Modules\Workflows\Notifications\WorkflowNotice;

/** A live run: steps really create tasks, ask for approvals and send messages. */
final readonly class LiveEffects implements Effects
{
    public function __construct(
        private Run $run,
        private string $workflowName,
        private string $requestedBy,
        private Jobs $jobs,
        private ApprovalRequests $approvals,
        private ClientMessages $client,
        private People $people,
        private Organisations $organisations,
    ) {}

    /** @param array<string, mixed> $step */
    public function simulated(string $kind, array $step): ?string
    {
        return null;
    }

    public function createTask(string $title, ?string $ownerId, ?\DateTimeInterface $dueAt, string $priority): string
    {
        // A task on the job's checklist (Sprint 20B, ADR-0037), not a separate job.
        return $this->jobs->addTaskForWorkflow($this->run->job_id, $title, $ownerId, $dueAt, 'workflows', $this->run->id);
    }

    public function askApproval(string $subjectType, string $title, ?int $amount, ?string $details): string
    {
        return $this->approvals->askFor($this->run->company_id, $subjectType, $title, $amount, $details, $this->run->job_id, $this->requestedBy, 'workflows', $this->run->id);
    }

    public function tellClient(string $text): string
    {
        return $this->client->tellJobClient($this->run->job_id, $text);
    }

    public function notify(array $userIds, string $subject, array $lines): void
    {
        if ($userIds === []) {
            return;
        }
        $host = $this->organisations->companyHost($this->run->company_id) ?? $this->organisations->currentGroup()->primaryHost ?? '';
        $port = config('uwh.web.port');
        $url = (string) config('uwh.web.scheme', 'https').'://'.$host.(is_numeric($port) ? ':'.$port : '').'/jobs/'.$this->run->job_id;
        $this->people->notify($userIds, (new WorkflowNotice($subject, $lines, $url, $this->workflowName))->withBrand($this->organisations->mailBrand($this->run->company_id)));
    }

    public function handOver(string $ownerId): void
    {
        $this->jobs->handOver($this->run->job_id, $ownerId);
    }

    public function createInCompany(string $companyId, string $title, string $description, ?string $ownerId): string
    {
        $parent = $this->jobs->brief($this->run->job_id);

        return $this->jobs->createForWorkflow($companyId, $title, $description, $ownerId, null, 'workflows', $this->run->id,
            'Handed over from '.($parent->reference ?? 'another company'), $parent->priority ?? 'normal')->id;
    }
}
