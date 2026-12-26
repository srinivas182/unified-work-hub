<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Where someone's pay goes is changing (Sprint 54C, ADR-0153):
 * - `approve`: to the other payroll people, who check and approve it;
 * - `yours`: to the employee, so a change they didn't ask for is spotted;
 * - `done` and `declined`: the outcome.
 */
final class BankChangeNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $kind, public string $employee, public string $last4, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            'approve' => "Check {$this->employee}’s new bank details",
            'yours' => 'Your bank details for pay are being changed',
            'done' => "{$this->employee}’s new bank details are now used for pay",
            default => "{$this->employee}’s bank change was declined",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->sentence());
        $mail = match ($this->kind) {
            'approve' => $mail->line("Someone asked to pay {$this->employee} into a new account ending {$this->last4}.")
                ->line('Before you approve, phone them on the number you already have (not one in an email) and check the account with them.')
                ->action('Check the change', $this->url),
            'yours' => $mail->line("Your pay is being moved to an account ending {$this->last4}. A second person checks it before it’s used.")
                ->line('If you didn’t ask for this, tell your manager or payroll straight away, by phone or in person.'),
            'done' => $mail->line("From the next pay run, pay goes to the account ending {$this->last4}."),
            default => $mail->line("The change to the account ending {$this->last4} wasn’t approved. Pay still goes to the old account."),
        };

        return $this->branded($mail);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Payroll', 'body' => $this->sentence(), 'data' => ['type' => 'payroll_bank', 'url' => $this->url]];
    }
}
