<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Contracts\InboxFiles;
use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Message;
use Illuminate\Support\Facades\Storage;

final readonly class InboxFileReader implements InboxFiles
{
    public function __construct(private InboxAccess $access) {}

    public function audio(string $attachmentId): ?array
    {
        $attachment = $this->access->visible(Attachment::query())->find($attachmentId);
        if ($attachment === null || ! str_starts_with($attachment->mime, 'audio/')) {
            return null;
        }
        // Must also be able to see the conversation it came in.
        $this->access->conversation((string) Message::query()->whereKey($attachment->message_id)->value('conversation_id'));
        $bytes = Storage::disk((string) config('uwh.inbox.attachments_disk'))->get($attachment->path);

        return $bytes === null ? null : ['bytes' => $bytes, 'mime' => $attachment->mime, 'name' => $attachment->name];
    }
}
