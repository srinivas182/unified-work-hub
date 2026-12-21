<?php

declare(strict_types=1);

namespace App\Modules\Chat\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * A push to colleagues' phones (no email: chat would flood inboxes). The
 * message text is not included; the app loads it when opened.
 */
final class NewChatMessage extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $fromName, public ?string $roomName, public string $roomId, public string $messageId) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['push'];
    }

    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->roomName ?? $this->fromName,
            'body' => $this->roomName !== null ? "{$this->fromName} sent a message" : 'Sent you a message',
            'data' => ['type' => 'chat', 'room_id' => $this->roomId, 'message_id' => $this->messageId],
        ];
    }
}
