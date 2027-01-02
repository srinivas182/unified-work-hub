<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Jobs;

use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Services\InboxContext;
use App\Modules\Inbox\Services\ReplySender;
use App\Modules\Organisation\Contracts\WorkspaceState;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends a saved reply; marks it failed after the last try so the team can see and resend. */
final class SendReply implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly string $groupId,
        public readonly ?string $companyId,
        public readonly string $messageId,
        public readonly ?string $senderName,
        /** @var array{name: string, language: string, parameters: list<string>}|null */
        public readonly ?array $template = null,
    ) {}

    /** While HQ has the workspace quarantined (Sprint 31C), replies wait; they go out within minutes of release. */
    public const HOLD_SECONDS = 600;

    public function handle(TenantContextManager $tenancy, ReplySender $sender, WorkspaceState $state): void
    {
        if ($state->quarantined($this->groupId)) {
            $tenancy->run($this->context(), fn () => Message::query()->whereKey($this->messageId)->where('delivery', '!=', 'sent')->update(['delivery' => 'held']));
            self::dispatch($this->groupId, $this->companyId, $this->messageId, $this->senderName, $this->template)->delay(now()->addSeconds(self::HOLD_SECONDS));

            return; // a fresh job, so waiting never uses up the tries
        }
        $tenancy->run($this->context(), function () use ($sender): void {
            $message = Message::query()->find($this->messageId);
            if ($message !== null && in_array($message->delivery, ['queued', 'held', 'failed', 'sending'], true)) {
                $sender->send($message, $this->senderName, $this->template);
                broadcast(new InboxChanged($message->company_id, $message->conversation_id));
            }
        });
    }

    public function failed(?\Throwable $e): void
    {
        $tenancy = app(TenantContextManager::class);
        $tenancy->run($this->context(), function (): void {
            // Stopped mid-send on the last try: we can't tell whether it went, so a person checks.
            Message::query()->whereKey($this->messageId)->where('delivery', 'sending')->update(['delivery' => 'unsure']);
            Message::query()->whereKey($this->messageId)->whereIn('delivery', ['queued', 'held'])->update(['delivery' => 'failed']);
        });
    }

    private function context(): TenantContext
    {
        return app(InboxContext::class)->for($this->groupId, $this->companyId);
    }
}
