<?php

declare(strict_types=1);

namespace App\Modules\Leave\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** News about leave: approved, not approved, cancelled, or you're covering (Sprint 26B). */
final class LeaveNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $what, public string $url, public ?string $comment = null, public ?string $who = null, public ?string $approvalCoverUrl = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'approved' => "Your leave is approved: {$this->what}",
            'declined' => "Your leave wasn’t approved: {$this->what}",
            'cancelled' => ($this->who ?? 'Someone')." cancelled their leave: {$this->what}",
            'covering' => "You’re covering for {$this->who}: {$this->what}",
            'short' => "Approved, but more than {$this->who} has left: {$this->what}",
            'changed' => ($this->who ?? 'Someone')." changed the last day of their leave: {$this->what}",
            default => "Leave: {$this->what}",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->sentence());
        if ($this->comment !== null && $this->comment !== '') {
            $m->line('“'.$this->comment.'”');
        }
        $m->line(match ($this->kind) {
            'approved' => 'It’s on your calendar.',
            'declined' => 'Talk to your manager, or choose other dates.',
            'covering' => 'Their tasks due while they’re away are yours now, and you’ll hear about their jobs.',
            'short' => 'Other leave was approved first, so their balance goes below nil. Agree how to sort out the difference (unpaid days, or from next year’s leave).',
            default => 'Nothing more to do.',
        });

        if ($this->approvalCoverUrl !== null) {
            // ADR-0171: people who approve for others are offered cover while they're away.
            $m->line('You approve requests for others. Choose who decides for you while you’re away, so nothing waits: '.$this->approvalCoverUrl);
        }

        return $this->branded($m->action('Open leave', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Leave', 'body' => $this->sentence(), 'data' => ['type' => 'leave', 'url' => $this->url]];
    }
}
