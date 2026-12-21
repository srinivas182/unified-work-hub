<?php

declare(strict_types=1);

namespace App\Modules\Work\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class JobAssignedToYou extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $reference, public string $title, public string $byName, public string $url, public ?string $due) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject("{$this->reference}: {$this->title}")
            ->line("{$this->byName} gave you {$this->reference}: {$this->title}.");
        if ($this->due !== null) {
            $mail->line("It’s due {$this->due}.");
        }

        return $mail->action('Open the job', $this->url);
    }
}
