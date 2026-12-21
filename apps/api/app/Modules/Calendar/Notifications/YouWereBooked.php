<?php

declare(strict_types=1);

namespace App\Modules\Calendar\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class YouWereBooked extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(
        public string $kind,
        public string $title,
        public CarbonImmutable $startsAt,
        public ?string $location,
        public string $byName,
        public string $url,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    private function what(): string
    {
        return $this->kind === 'site_visit' ? 'a site visit' : 'a meeting';
    }

    private function when(): string
    {
        return $this->startsAt->setTimezone('Africa/Johannesburg')->format('D j M, H:i');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded(new MailMessage)
            ->subject("{$this->byName} booked you for {$this->what()}: {$this->title}")
            ->line("{$this->byName} booked you for {$this->what()}: {$this->title}, on {$this->when()}.");
        if ($this->location !== null && $this->location !== '') {
            $mail->line("Where: {$this->location}");
        }

        return $mail->line('If you’ve connected your Outlook or Google calendar, it’s already there.')->action('Open the calendar', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => ucfirst($this->what()), 'body' => "{$this->byName} booked you for {$this->when()}", 'data' => ['type' => 'calendar', 'url' => $this->url]];
    }
}
