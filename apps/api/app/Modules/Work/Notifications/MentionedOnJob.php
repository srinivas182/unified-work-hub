<?php

declare(strict_types=1);

namespace App\Modules\Work\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class MentionedOnJob extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $reference, public string $title, public string $byName, public string $excerpt, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)
            ->subject("{$this->byName} mentioned you on {$this->reference}")
            ->line("{$this->byName} mentioned you on {$this->reference}: {$this->title}")
            ->line('“'.$this->excerpt.'”')
            ->action('Reply', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => $this->reference, 'body' => "{$this->byName} mentioned you", 'data' => ['type' => 'job', 'url' => $this->url]];
    }
}
