<?php

declare(strict_types=1);

namespace App\Modules\Property\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Something on a lease needs doing soon: renewal, escalation, the ingoing copy or the outgoing inspection (Sprint 28A). */
final class LeaseComing extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $unit, public string $tenant, public string $when, public int $days, public ?int $newRentMinor, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        $in = match ($this->days) {
            0 => 'today',
            1 => 'tomorrow',
            default => "in {$this->days} days",
        };

        return match ($this->kind) {
            'renewal' => "{$this->tenant}’s lease at {$this->unit} ends {$in} ({$this->when}): renew it or give notice",
            'escalation' => "Rent at {$this->unit} goes up {$in} ({$this->when})".($this->newRentMinor !== null ? ' to R '.number_format($this->newRentMinor / 100, 2, '.', ' ') : '').": let {$this->tenant} know",
            'ingoing_copy' => "{$this->tenant} moves out of {$this->unit} {$in}: send them their ingoing inspection so they can fix things first",
            default => "Book the joint outgoing inspection at {$this->unit} with {$this->tenant}: the lease ends {$in} ({$this->when})",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence()))->line($this->sentence().'.')->action('Open the unit', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Lease', 'body' => $this->sentence(), 'data' => ['type' => 'lease', 'url' => $this->url]];
    }
}
