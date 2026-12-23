<?php

declare(strict_types=1);

namespace App\Modules\Time\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A job is close to, or over, its budget (Sprint 24C). */
final class BudgetNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public bool $over, public string $reference, public string $title, public int $percent, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return $this->over ? "{$this->reference} is over budget ({$this->percent}%)" : "{$this->reference} has used {$this->percent}% of its budget";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())
            ->line("{$this->reference} {$this->title}: ".($this->over ? 'cost is now more than the budget.' : 'cost is getting close to the budget.'))
            ->line('Open the job to see labour and purchases, and change the budget or talk to the client.')
            ->action('Open the job', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Budget', 'body' => $this->sentence(), 'data' => ['type' => 'budget', 'url' => $this->url]];
    }
}
