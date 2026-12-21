<?php

declare(strict_types=1);

namespace App\Modules\Documents\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class DocumentDeclined extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $title, public string $signerName, public ?string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject("Declined: {$this->title}")
            ->line("{$this->signerName} declined to sign “{$this->title}”.");

        return $this->reason !== null && trim($this->reason) !== '' ? $mail->line('Their reason: '.$this->reason) : $mail;
    }
}
