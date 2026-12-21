<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirms the person owns their work address; then the invite link lets them in. */
final class ConfirmEmailToJoin extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $companyName, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("Confirm your email to join {$this->companyName}")
            ->line("Confirm this is your email address and you’ll be in {$this->companyName} straight away.")
            ->action('Confirm my email', $this->url)
            ->line('The link works for 48 hours. If you didn’t ask to join, ignore this email.'));
    }
}
