<?php

declare(strict_types=1);

namespace App\Modules\Work\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Work arriving from, or finished for, another company in the group. */
final class WorkOrderUpdate extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $subject, public string $line, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded(new MailMessage)->subject($this->subject)->line($this->line)->action('Open it', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => $this->subject, 'body' => $this->line, 'data' => ['type' => 'job', 'url' => $this->url]];
    }
}
