<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the person who asked how it ended. */
final class ApprovalOutcome extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $status, public string $title, public string $byName, public ?string $comment, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject(($this->status === 'approved' ? 'Approved: ' : 'Not approved: ').$this->title)
            ->line($this->status === 'approved'
                ? "{$this->title} is approved. Last approval by {$this->byName}."
                : "{$this->byName} did not approve {$this->title}.");
        if ($this->comment !== null && $this->comment !== '') {
            $mail->line("They said: “{$this->comment}”");
        }

        return $mail->action('Open the approval', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->status === 'approved' ? 'Approved' : 'Not approved',
            'body' => $this->status === 'approved' ? 'Your request was approved' : "{$this->byName} did not approve your request",
            'data' => ['type' => 'approval', 'url' => $this->url],
        ];
    }
}
