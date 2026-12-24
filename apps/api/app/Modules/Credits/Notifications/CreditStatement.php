<?php

declare(strict_types=1);

namespace App\Modules\Credits\Notifications;

use App\Modules\Credits\Services\Credits;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Last month's WhatsApp credit, one line per company, with the detail attached (Sprint 29D). */
final class CreditStatement extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param  list<array{wallet: string, month: string, opening: int, closing: int, topups: int, spent: int, messages: int, csv: string}>  $statements */
    public function __construct(public string $month, public array $statements, public string $host) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded((new MailMessage)->subject("WhatsApp credit for {$this->month}"));
        foreach ($this->statements as $s) {
            $mail->line("**{$s['wallet']}**: {$s['messages']} messages, ".Credits::rand($s['spent']).' spent, '.Credits::rand($s['topups']).' topped up. '.Credits::rand($s['closing']).' left.');
            $mail->attachData($s['csv'], 'whatsapp-credit-'.str_replace(' ', '-', strtolower($s['wallet'])).'.csv', ['mime' => 'text/csv']);
        }

        return $mail->action('See WhatsApp credit', 'https://'.$this->host.'/settings/credits');
    }
}
