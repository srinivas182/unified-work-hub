<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * We tell a workspace's owners that their data may have been reached by someone
 * who shouldn't have (POPIA s21(2): an operator tells the responsible party at once).
 * The owners then decide on telling the Regulator and their people (s22).
 */
final class SecurityCompromiseNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $whatHappened, public string $dataKinds, public string $foundOn, public ?string $whatToDo) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('Important: a security problem that may affect your workspace')
            ->line("On {$this->foundOn} we found a security problem that may have let someone see personal information in your workspace.")
            ->line('What happened: '.$this->whatHappened)
            ->line('Information that may be affected: '.$this->dataKinds);
        if ($this->whatToDo !== null && trim($this->whatToDo) !== '') {
            $mail->line('What we suggest you do: '.trim($this->whatToDo));
        }

        return $mail
            ->line('Under POPIA (section 22) your business must tell the Information Regulator, on its eServices portal, and the people affected, as soon as reasonably possible. We will help with the details you need.')
            ->line('Reply to this email with any questions. Our Information Officer is following this personally.');
    }
}
