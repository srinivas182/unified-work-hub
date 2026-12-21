<?php

declare(strict_types=1);

namespace App\Modules\Documents\Notifications;

use App\Support\Mail\BrandsMail;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class PleaseSign extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(
        public string $signerName,
        public string $title,
        public string $companyName,
        public string $senderName,
        public ?string $note,
        public string $url,
        public CarbonImmutable $expiresAt,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject("{$this->companyName} sent you “{$this->title}” to sign")
            ->greeting("Hi {$this->signerName},")
            ->line("{$this->senderName} at {$this->companyName} asked you to sign “{$this->title}”.");
        if ($this->note !== null && trim($this->note) !== '') {
            $mail->line('Their message: '.mb_substr(trim($this->note), 0, 1000));
        }

        return $mail->action('Read and sign', $this->url)
            ->line('You’ll get a one-time code by email to confirm it’s you. The link works until '.$this->expiresAt->setTimezone('Africa/Johannesburg')->format('j M Y').'.')
            ->line('If you weren’t expecting this, you can ignore this email.');
    }
}
