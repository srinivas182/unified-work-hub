<?php

declare(strict_types=1);

namespace App\Modules\Targets\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminder (half the time used), warning (close to the time target) or
 * escalation (over it, with the automatic summary).
 */
final class TimeTargetAlert extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param list<string> $summary */
    public function __construct(
        public string $stage,
        public string $reference,
        public string $title,
        public ?string $dueText,
        public array $summary,
        public string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage);

        return match ($this->stage) {
            'reminder' => $mail->subject("Half the time is used: {$this->reference} {$this->title}")
                ->line("Half of the time for {$this->reference} “{$this->title}” is used.".($this->dueText !== null ? " It’s due {$this->dueText}." : ''))
                ->action('Open the job', $this->url),
            'warning' => $mail->subject("Nearly due: {$this->reference} {$this->title}")
                ->line("{$this->reference} “{$this->title}” is close to its time target.".($this->dueText !== null ? " It’s due {$this->dueText}." : ''))
                ->line('If it can’t be done in time, tell the client and your supervisor now.')
                ->action('Open the job', $this->url),
            default => $this->escalation($mail),
        };
    }

    private function escalation(MailMessage $mail): MailMessage
    {
        $mail->subject("Over time: {$this->reference} {$this->title}");
        foreach ($this->summary as $line) {
            $mail->line($line);
        }

        return $mail->line('You’re getting this because you’re next in the escalation chain for this job.')->action('Open the job', $this->url);
    }

    /** Lock-screen safe: the job number only, never client names or details. */
    public function toPush(object $notifiable): array
    {
        [$title, $body] = match ($this->stage) {
            'reminder' => ['Half the time is used', "{$this->reference}: half its time is used"],
            'warning' => ['Nearly due', "{$this->reference} is close to its time target"],
            default => ['Over time', "{$this->reference} is over its time target"],
        };

        return ['title' => $title, 'body' => $body, 'data' => ['type' => 'job', 'url' => $this->url]];
    }
}
