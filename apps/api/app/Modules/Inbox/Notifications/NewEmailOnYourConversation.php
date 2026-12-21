<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The customer wrote again on a conversation that is yours. No email content is copied. */
final class NewEmailOnYourConversation extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $subject, public string $fromName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("New reply: {$this->subject}")
            ->line("{$this->fromName} replied to “{$this->subject}”, which is yours.")
            ->action('Open the email', $this->url));
    }

    /** No names or subject on the lock screen: they may hold a customer's details. */
    public function toPush(object $notifiable): array
    {
        return ['title' => 'Inbox', 'body' => 'A customer replied to a conversation that’s yours', 'data' => ['type' => 'inbox', 'url' => $this->url]];
    }
}
