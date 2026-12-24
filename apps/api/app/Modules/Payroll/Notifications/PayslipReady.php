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
 * "Your payslip is ready" (Sprint 37C). The email and push carry no amounts:
 * pay is personal, so people sign in to see it (POPIA, minimum data).
 */
final class PayslipReady extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $label, public string $payDate, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return "Your payslip for {$this->label} is ready";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->branded((new MailMessage)->subject($this->sentence())
            ->line('Pay day is '.$this->payDate.'. Sign in to see your payslip or save it as a PDF.')
            ->action('Open my payslips', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Payslip', 'body' => $this->sentence(), 'data' => ['type' => 'payslip', 'url' => $this->url]];
    }
}
