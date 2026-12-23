<?php

declare(strict_types=1);

namespace App\Modules\Time\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** News about your timesheet: approved, sent back, or a reminder to send it (Sprint 24B). */
final class TimeNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $week, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'approved' => "Your timesheet for the week of {$this->week} was approved",
            'returned' => "Your timesheet for the week of {$this->week} was sent back",
            default => "Please send your timesheet for the week of {$this->week}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $line = match ($this->kind) {
            'approved' => 'Nothing more to do.',
            'returned' => 'Open it to see the comment, fix the hours and send it again.',
            default => 'Check your hours and press "Send for approval".',
        };

        return $this->branded((new MailMessage)->subject($this->sentence())->line($line)->action('Open my timesheet', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Timesheet', 'body' => $this->sentence(), 'data' => ['type' => 'timesheet', 'url' => $this->url]];
    }
}
