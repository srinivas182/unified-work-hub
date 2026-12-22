<?php

declare(strict_types=1);

namespace App\Modules\Work\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone gave you a task inside a job (Sprint 20B). */
final class TaskAssignedToYou extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $task, public string $reference, public string $byName, public string $url, public ?string $due) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject("New task on {$this->reference}: {$this->task}")
            ->line("{$this->byName} gave you a task on {$this->reference}: {$this->task}.");
        if ($this->due !== null) {
            $mail->line("It’s due {$this->due}.");
        }

        return $mail->action('Open it', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => "Task on {$this->reference}", 'body' => $this->task, 'data' => ['type' => 'job', 'url' => $this->url]];
    }
}
