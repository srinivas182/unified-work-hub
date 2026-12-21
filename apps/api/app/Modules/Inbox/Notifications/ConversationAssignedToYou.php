<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ConversationAssignedToYou extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $subject, public string $byName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("{$this->byName} gave you an email: {$this->subject}")
            ->line("{$this->byName} gave you the email “{$this->subject}” to deal with.")
            ->action('Open the email', $this->url));
    }

    /** No subject on the lock screen: it may hold a customer's details. */
    public function toPush(object $notifiable): array
    {
        return ['title' => 'Inbox', 'body' => "{$this->byName} gave you a customer message", 'data' => ['type' => 'inbox', 'url' => $this->url]];
    }
}
