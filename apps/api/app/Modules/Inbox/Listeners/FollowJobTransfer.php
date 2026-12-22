<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Listeners;

use App\Modules\Inbox\Models\Conversation;
use App\Modules\Work\Events\JobTransferred;

/** Emails and chats stay linked to a job that moved to another company. */
final readonly class FollowJobTransfer
{
    public function handle(JobTransferred $event): void
    {
        Conversation::query()->where('job_id', $event->jobId)->update(['job_company_id' => $event->toCompanyId]);
    }
}
