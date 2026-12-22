<?php

declare(strict_types=1);

namespace App\Modules\Routing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A company proposed words for sending requests to it; a group admin approves. */
final class RulesToApprove extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $company, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded(new MailMessage)
            ->subject("{$this->company} proposed a routing rule")
            ->line("{$this->company} set itself up and proposed words for sending requests to it. The rule stays off until you approve it.")
            ->action('Check and approve', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Routing rule to approve', 'body' => "{$this->company} proposed words for requests", 'data' => ['type' => 'routing', 'url' => $this->url]];
    }
}
