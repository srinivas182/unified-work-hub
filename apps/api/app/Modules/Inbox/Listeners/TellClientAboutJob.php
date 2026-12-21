<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Listeners;

use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Services\Replies;
use App\Modules\Inbox\Services\WhatsAppTemplates;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Work\Contracts\Jobs;
use App\Modules\Work\Events\JobStatusChanged;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * When a job that came from a WhatsApp conversation moves on, tell the client
 * with the number's chosen template (if the company switched this on):
 * {{1}} = the job number, {{2}} = its new status.
 */
final readonly class TellClientAboutJob
{
    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private Jobs $jobs,
        private WhatsAppTemplates $templates,
        private Replies $replies,
    ) {}

    public function handle(JobStatusChanged $event): void
    {
        $job = $this->jobs->find($event->jobId);
        if ($job === null) {
            return;
        }
        $this->tenancy->run(new TenantContext($event->groupId, $this->organisations->companyIds(), $this->tenancy->current()?->userId), function () use ($event, $job): void {
            $conversation = Conversation::query()->with('mailbox')->where('job_id', $event->jobId)->where('channel', 'whatsapp')->first();
            $settings = $conversation?->mailbox?->settings['job_updates'] ?? null;
            if ($conversation === null || ! is_array($settings)) {
                return;
            }
            if (($settings['when'] ?? 'done') === 'done' && $event->category !== 'done') {
                return;
            }
            try {
                $template = $this->templates->find($conversation, (string) $settings['template'], (string) $settings['language']);
                $parameters = array_slice([$job->reference, $job->statusName], 0, $template['variables']);
                if (count($parameters) !== $template['variables']) {
                    return; // a template needing more than the number and status can't be filled automatically
                }
                $this->replies->template($conversation, $template['name'], $template['language'], $parameters, $template['body'], null, checkAccess: false);
            } catch (ProblemException $e) {
                report($e); // never block the job change because a message couldn't be sent
            }
        });
    }
}
