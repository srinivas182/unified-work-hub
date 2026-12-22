<?php

declare(strict_types=1);

namespace App\Modules\Workflows\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A message or escalation from a workflow step. */
final class WorkflowNotice extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param list<string> $lines */
    public function __construct(public string $subject, public array $lines, public string $url, public string $workflow) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->action('Open the job', $this->url)->line("Sent by the workflow “{$this->workflow}”.");
    }

    /** Lock-screen safe: the job number only. */
    public function toPush(object $notifiable): array
    {
        $ref = explode(':', $this->subject)[0];

        return ['title' => str_starts_with($this->subject, 'Escalated') ? 'Escalated' : 'Workflow', 'body' => mb_strimwidth($ref, 0, 60), 'data' => ['type' => 'job', 'url' => $this->url]];
    }
}
