<?php

declare(strict_types=1);

namespace App\Modules\Routing\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** New requests nobody could place, or ones that have waited too long. No client details in the message. */
final class RequestsToSort extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public int $waiting, public bool $late, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->late ? ['mail', 'push'] : ['push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded(new MailMessage)
            ->subject('Requests waiting too long to be sorted')
            ->line("{$this->waiting} ".($this->waiting === 1 ? 'request is' : 'requests are').' waiting to be sent to a company, and one has passed its time limit.')
            ->action('Sort them', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->late ? 'Waiting too long' : 'New request to sort',
            'body' => "{$this->waiting} ".($this->waiting === 1 ? 'request needs' : 'requests need').' a company',
            'data' => ['type' => 'triage', 'url' => $this->url],
        ];
    }
}
