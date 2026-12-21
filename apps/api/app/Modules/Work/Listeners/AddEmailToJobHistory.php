<?php

declare(strict_types=1);

namespace App\Modules\Work\Listeners;

use App\Modules\Inbox\Events\EmailReceived;
use App\Modules\Work\Models\Job;
use App\Modules\Work\Services\JobHistory;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/** A new email on a conversation that became a job shows in the job's history (team only). */
final readonly class AddEmailToJobHistory
{
    public function __construct(private TenantContextManager $tenancy, private JobHistory $history) {}

    public function handle(EmailReceived $event): void
    {
        if ($event->jobId === null || $event->jobCompanyId === null || $event->newConversation) {
            return;
        }
        $this->tenancy->run(new TenantContext($event->groupId, [$event->jobCompanyId]), function () use ($event): void {
            $job = Job::query()->find($event->jobId);
            if ($job !== null) {
                $this->history->add($job, 'email_received', ['subject' => $event->subject, 'conversation_id' => $event->conversationId], 'internal');
            }
        });
    }
}
