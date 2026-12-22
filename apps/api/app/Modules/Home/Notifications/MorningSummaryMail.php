<?php

declare(strict_types=1);

namespace App\Modules\Home\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The morning summary by email (when WhatsApp isn't chosen or can't be used). */
final class MorningSummaryMail extends Notification
{
    use BrandsMail;
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(public array $lines, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)->subject('Your morning summary');
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Open your dashboard', $this->url)->line('You can change or stop this summary under Settings, Morning summary.');
    }
}
