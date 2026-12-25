<?php

declare(strict_types=1);

namespace App\Modules\Hq\Notifications;

use App\Modules\Hq\Services\Billing\Prices;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Emails to a security researcher about their report (Sprint 46B). */
final class SecurityReportMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $reference, public string $status, public ?string $note = null, public ?int $rewardMinor = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject("Security report {$this->reference}: ".match ($this->status) {
            'new' => 'received, thank you',
            'triaging' => 'we’re looking into it',
            'valid' => 'confirmed',
            'fixed' => 'fixed',
            'duplicate' => 'already reported',
            default => 'our answer',
        });
        $mail->line(match ($this->status) {
            'new' => 'Thank you for reporting this to us. We’ll reply within 3 working days, and keep you posted until it’s resolved. Please don’t share it publicly until we’ve fixed it.',
            'triaging' => 'We’re checking your report now.',
            'valid' => 'We confirmed your report and we’re fixing it.',
            'fixed' => 'We’ve fixed the problem you reported. Thank you for helping keep our customers safe.',
            'duplicate' => 'Someone reported this before you, so it isn’t eligible for a reward. Thank you all the same.',
            default => 'After checking, we don’t think this is a security problem.',
        });
        if ($this->rewardMinor !== null && $this->rewardMinor > 0) {
            $mail->line('Your reward: '.Prices::money($this->rewardMinor).'. We’ll be in touch to pay it.');
        }
        if ($this->note !== null && trim($this->note) !== '') {
            $mail->line('From our team: '.$this->note);
        }

        return $mail;
    }
}
