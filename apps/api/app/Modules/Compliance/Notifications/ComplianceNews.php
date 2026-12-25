<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A check that failed or was missed, or a certificate about to expire (Sprint 44A). */
final class ComplianceNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $what, public int $count, public ?string $date) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'failed' => "{$this->what}: {$this->count} ".($this->count === 1 ? 'thing needs' : 'things need').' fixing. A job was made for each.',
            'missed' => "Missed: {$this->what}".($this->count > 1 ? " ({$this->count} times)" : '').'. Nobody did it in time.',
            'cert_expired' => "Expired: {$this->what} (on {$this->date}). Renew it as soon as you can.",
            default => "{$this->what} expires on {$this->date}".($this->count === 0 ? ' (today)' : " (in {$this->count} days)").'. Time to renew it.',
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())->line($this->sentence())->line('Open Compliance to see the details.'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Compliance', 'body' => $this->sentence(), 'data' => ['type' => 'compliance']];
    }
}
