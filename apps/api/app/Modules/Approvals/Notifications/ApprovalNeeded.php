<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** "Please approve" (new, reminder, or escalated to you with a summary). */
final class ApprovalNeeded extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param list<string> $summary */
    public function __construct(
        public string $stage,
        public string $title,
        public string $amountText,
        public string $requesterName,
        public ?string $details,
        public string $url,
        public bool $quick,
        public array $summary = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = $this->title.($this->amountText !== '' ? " ({$this->amountText})" : '');
        $mail = $this->branded(new MailMessage)->subject(match ($this->stage) {
            'reminder' => "Reminder: please approve {$what}",
            'escalated' => "Waiting too long: please approve {$what}",
            default => "Please approve: {$what}",
        });
        $mail->line("{$this->requesterName} asks you to approve: {$what}.");
        if ($this->details !== null && $this->details !== '') {
            $mail->line($this->details);
        }
        foreach ($this->summary as $line) {
            $mail->line($line);
        }

        return $mail->action($this->quick ? 'Approve or reject' : 'Open in the app to decide', $this->url)
            ->line($this->quick ? 'The button opens a page where you approve or reject. You don’t need to sign in. Don’t forward this email.' : 'Amounts this size must be approved in the app, signed in.');
    }

    /** Lock-screen safe: no amounts or client details. */
    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->stage === 'reminder' ? 'Reminder: approval needed' : 'Approval needed',
            'body' => "{$this->requesterName} asks for your approval",
            'data' => ['type' => 'approval', 'url' => $this->url],
        ];
    }
}
