<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A contract to decide on, one that renewed on its own, or one that ended (Sprint 43B). */
final class ContractNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $title, public string $party, public string $renewal, public ?string $ends, public ?string $decideBy, public int $left) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        $when = match (true) {
            $this->left < 0 => 'the notice date has passed',
            $this->left === 0 => 'decide today',
            default => "decide by {$this->decideBy}",
        };

        return match ($this->kind) {
            'auto_renewed' => "Renewed on its own: {$this->title} ({$this->party}), now until {$this->ends}",
            'ended' => "Contract ended: {$this->title} ({$this->party})",
            default => ($this->renewal === 'auto' ? "Renews on its own on {$this->ends}" : ($this->renewal === 'none' ? "Ends on {$this->ends}" : "Up for renewal on {$this->ends}"))
                .": {$this->title} ({$this->party}), {$when}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())->line($this->sentence().'.')
            ->line($this->kind === 'decide' ? 'Open the contract in Contracts to renew it, or mark that it won’t be renewed.' : 'You can see its history in Contracts.'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Contracts', 'body' => $this->sentence(), 'data' => ['type' => 'contract']];
    }
}
