<?php

declare(strict_types=1);

namespace App\Modules\Work\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class JobAssignedToYou extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param string $word the company's word for a job ("matter", "ticket"…) */
    public function __construct(public string $reference, public string $title, public string $byName, public string $url, public ?string $due, public string $word = 'job') {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject("{$this->reference}: {$this->title}")
            ->line("{$this->byName} gave you a {$this->word}: {$this->reference}, {$this->title}.");
        if ($this->due !== null) {
            $mail->line("It’s due {$this->due}.");
        }

        return $mail->action("Open the {$this->word}", $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => $this->reference, 'body' => "{$this->byName} gave you {$this->reference}", 'data' => ['type' => 'job', 'url' => $this->url]];
    }
}
