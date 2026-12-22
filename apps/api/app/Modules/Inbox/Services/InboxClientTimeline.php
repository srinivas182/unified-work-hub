<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Clients\Contracts\ClientTimelineSource;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Permissions;

/** A client's emails and WhatsApps on their page (Sprint 21B), only from inboxes the person may see. */
final readonly class InboxClientTimeline implements ClientTimelineSource
{
    public function __construct(private InboxAccess $access) {}

    public function forClient(string $clientId, array $emails, array $phones): array
    {
        if ($emails === [] && $phones === []) {
            return [];
        }
        $rows = $this->access->visible(Conversation::query(), Permissions::VIEW)
            ->where(fn ($q) => $q->whereIn('contact_email', $emails ?: ['-'])->orWhereIn('contact_phone', $phones ?: ['-']))
            ->latest('last_message_at')->limit(50)->get();

        return array_values($rows->map(fn (Conversation $c): array => [
            'kind' => $c->channel === 'whatsapp' ? 'whatsapp' : 'email',
            'id' => $c->id,
            'title' => $c->subject,
            'detail' => $c->message_count > 1 ? "{$c->message_count} messages" : null,
            'at' => ($c->last_message_at ?? $c->created_at)?->toIso8601String() ?? '',
            'status' => $c->status,
            'company_id' => $c->company_id,
            'link' => "/inbox?conversation={$c->id}",
        ])->all());
    }
}
