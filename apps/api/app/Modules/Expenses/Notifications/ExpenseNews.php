<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A claim was approved, turned down or paid (Sprint 43C). */
final class ExpenseNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $what, public string $amount, public ?string $reason, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'approved' => "Approved: {$this->what}, {$this->amount}. It will be paid back to you.",
            'declined' => "Not approved: {$this->what}, {$this->amount}".($this->reason !== null ? " ({$this->reason})" : '').'.',
            default => "Paid back: {$this->what}, {$this->amount}.",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())->line($this->sentence())->action('Open your claims', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Expenses', 'body' => $this->sentence(), 'data' => ['type' => 'expense', 'url' => $this->url]];
    }
}
