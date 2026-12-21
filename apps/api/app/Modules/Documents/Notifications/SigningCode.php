<?php

declare(strict_types=1);

namespace App\Modules\Documents\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent at once (not queued): the signer is waiting for it. */
final class SigningCode extends Notification
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $code, public string $title) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded(new MailMessage)
            ->subject("Your code to sign “{$this->title}”: {$this->code}")
            ->line("Your code is **{$this->code}**. It works for 10 minutes.")
            ->line('Never share it. Nobody from the company will ask you for it.');
    }
}
