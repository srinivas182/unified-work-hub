<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Jobs;

use App\Modules\Inbox\MailProviders\WhatsAppCloud;
use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Saves a WhatsApp photo, document or voice note privately (Meta keeps media for a limited time). */
final class FetchWhatsAppMedia implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(
        public readonly string $groupId,
        public readonly ?string $companyId,
        public readonly string $messageId,
        public readonly string $mediaId,
        public readonly string $name,
    ) {}

    public function handle(TenantContextManager $tenancy, WhatsAppCloud $whatsapp): void
    {
        $tenancy->run(new TenantContext($this->groupId, $this->companyId !== null ? [$this->companyId] : []), function () use ($whatsapp): void {
            $message = Message::query()->find($this->messageId);
            $mailbox = $message !== null ? Mailbox::query()->find($message->mailbox_id) : null;
            if ($message === null || $mailbox === null || Attachment::query()->where('message_id', $message->id)->exists()) {
                return;
            }
            $file = $whatsapp->media($mailbox, $this->mediaId);
            if ($file === null || strlen($file['content']) > (int) config('uwh.inbox.max_message_mb') * 1024 * 1024) {
                return;
            }
            $path = "inbox/{$this->groupId}/{$message->id}/".Str::uuid7()->toString();
            Storage::disk((string) config('uwh.inbox.attachments_disk'))->put($path, $file['content']);
            $name = trim(str_replace(['/', '\\', "\0"], '-', $this->name)) ?: 'file';
            Attachment::create([
                'company_id' => $message->company_id,
                'message_id' => $message->id,
                'name' => mb_substr($name, 0, 200),
                'mime' => mb_substr(strtolower($file['mime']), 0, 120),
                'size' => strlen($file['content']),
                'path' => $path,
            ]);
        });
    }
}
