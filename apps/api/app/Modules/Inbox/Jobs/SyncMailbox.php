<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Jobs;

use App\Modules\Inbox\MailProviders\MailboxNeedsReconnect;
use App\Modules\Inbox\MailProviders\MailProviders;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Services\InboundMail;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Brings new mail in from a connected mailbox. One run per mailbox at a time;
 * the cursor is saved after each page so a failure never repeats much work,
 * and an email seen twice is stored once.
 */
final class SyncMailbox implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const MAX_PAGES = 8;

    public int $tries = 3;

    public int $timeout = 240;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $groupId, public readonly ?string $companyId, public readonly string $mailboxId) {}

    public function uniqueId(): string
    {
        return $this->mailboxId;
    }

    public function handle(TenantContextManager $tenancy, MailProviders $providers, InboundMail $inbound): void
    {
        $context = new TenantContext($this->groupId, $this->companyId !== null ? [$this->companyId] : []);
        $tenancy->run($context, function () use ($providers, $inbound): void {
            $mailbox = Mailbox::query()->find($this->mailboxId);
            if ($mailbox === null || ! $mailbox->isConnected() || $mailbox->status !== Mailbox::STATUS_ACTIVE) {
                return;
            }
            $provider = $providers->get($mailbox->kind);
            try {
                for ($page = 0; $page < self::MAX_PAGES; $page++) {
                    $batch = $provider->fetch($mailbox);
                    foreach ($batch->emails as $email) {
                        $inbound->receive($mailbox, $email->raw, $email->threadKey, $email->externalId);
                    }
                    $mailbox->forceFill(['sync_cursor' => $batch->cursor, 'last_synced_at' => now(), 'last_error' => null])->save();
                    if (! $batch->more) {
                        break;
                    }
                }
            } catch (MailboxNeedsReconnect $e) {
                $mailbox->forceFill([
                    'status' => Mailbox::STATUS_NEEDS_RECONNECT,
                    'last_error' => 'The mailbox stopped accepting our access. Connect it again.',
                ])->save();
            }
        });
    }
}
