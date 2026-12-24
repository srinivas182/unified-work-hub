<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Jobs;

use App\Modules\Organisation\Contracts\WorkspaceState;
use Closure;

/**
 * Background work for a quarantined workspace waits (Sprint 31C, ADR-0084).
 * A pipe on every job: one that belongs to a quarantined group is put back on
 * the queue for later instead of running, so reminders, automations, charges
 * and outgoing messages pause. Work that only receives (mail and WhatsApp
 * coming in, calendar sync) or reports to HQ carries on, so nothing is lost.
 */
final readonly class HoldWhileQuarantined
{
    public const RETRY_SECONDS = 600;

    /** Jobs that keep running: they receive, report to HQ, or check the hold themselves. */
    private const KEEP_RUNNING = [
        'App\Modules\Inbox\Jobs\SyncMailbox',
        'App\Modules\Inbox\Jobs\FetchWhatsAppMedia',
        'App\Modules\Inbox\Jobs\SendReply', // marks the reply "held" and waits itself
        'App\Modules\Calendar\Jobs\SyncCalendar',
        'App\Modules\Routing\Jobs\RouteConversation',
        'App\Modules\Purchasing\Jobs\ReadSupplierInvoice',
        'App\Modules\Identity\Jobs\ReportUsage',
        'App\Modules\Identity\Jobs\RecordFailedSignIn',
        'App\Modules\Identity\Jobs\SyncPersonToDirectory',
        'App\Modules\Organisation\Jobs\SyncGroupToDirectory',
        'App\Modules\Feedback\Jobs\SendFeedbackToHq',
    ];

    public function __construct(private WorkspaceState $state) {}

    public function handle(object $command, Closure $next): mixed
    {
        $groupId = property_exists($command, 'groupId') ? $command->groupId : null;
        if (! is_string($groupId) || in_array($command::class, self::KEEP_RUNNING, true) || ! $this->state->quarantined($groupId)) {
            return $next($command);
        }
        $queued = property_exists($command, 'job') && is_object($command->job) && method_exists($command->job, 'getConnectionName')
            && $command->job->getConnectionName() !== 'sync';
        if ($queued) {
            dispatch(clone $command)->delay(now()->addSeconds(self::RETRY_SECONDS)); // scheduled jobs that run again anyway may be skipped by their unique lock
        }

        return null;
    }
}
