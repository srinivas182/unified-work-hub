<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InvitationToJoin extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(
        private readonly string $inviterName,
        private readonly string $companyName,
        private readonly string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("{$this->inviterName} invited you to {$this->companyName}")
            ->line("{$this->inviterName} invited you to join {$this->companyName} on Unified Work Hub.")
            ->action('Accept the invitation', $this->url)
            ->line('The invitation works for 7 days.'));
    }
}
