<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the people who can approve that someone used an invite link and is waiting. */
final class JoinRequestWaiting extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $personName, public string $companyName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("{$this->personName} wants to join {$this->companyName}")
            ->line("{$this->personName} used an invite link to join {$this->companyName}. They can’t get in until someone approves them.")
            ->action('Review the request', $this->url)
            ->line('If you don’t know this person, decline the request.'));
    }
}
