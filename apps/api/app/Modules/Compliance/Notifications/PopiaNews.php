<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A POPIA request coming due, or a security compromise to report (Sprint 44B). No personal details go in the message. */
final class PopiaNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public ?string $requester, public ?int $left) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        if ($this->kind === 'breach') {
            return 'A security compromise was recorded. Report it to the Information Regulator and the people affected as soon as you reasonably can.';
        }

        return 'A POPIA request must be answered '.(($this->left ?? 0) <= 0 ? 'today' : "within {$this->left} days").'.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())->line($this->sentence())->line('Open Compliance → POPIA to see it.'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'POPIA', 'body' => $this->sentence(), 'data' => ['type' => 'popia']];
    }
}
