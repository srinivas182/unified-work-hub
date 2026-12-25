<?php

declare(strict_types=1);

namespace App\Modules\Field\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A visit given to a technician, moved, or given to someone else (Sprint 42A). */
final class VisitNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $reference, public string $title, public string $when, public ?string $address) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['push', 'mail'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'moved' => "Visit moved: {$this->reference} now {$this->when}",
            'taken' => "Visit given to someone else: {$this->reference} on {$this->when}",
            default => "New visit: {$this->reference} on {$this->when}".($this->address !== null ? ", {$this->address}" : ''),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())
            ->line("{$this->reference} {$this->title}")
            ->line('When: '.$this->when.($this->address !== null ? ". Where: {$this->address}" : ''))
            ->line($this->kind === 'taken' ? 'You don’t need to go.' : 'It’s in My visits on your phone, also with no signal.'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Visits', 'body' => $this->sentence(), 'data' => ['type' => 'visit']];
    }
}
