<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ConversationAssignedToYou extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $subject, public string $byName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("{$this->byName} gave you an email: {$this->subject}")
            ->line("{$this->byName} gave you the email “{$this->subject}” to deal with.")
            ->action('Open the email', $this->url));
    }
}
