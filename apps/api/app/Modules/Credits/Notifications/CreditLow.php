<?php

declare(strict_types=1);

namespace App\Modules\Credits\Notifications;

use App\Modules\Credits\Services\Credits;
use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** WhatsApp credit is running low, or an automatic top-up didn't go through (Sprint 29D). */
final class CreditLow extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $wallet, public int $balance, public string $host, public ?int $autoTopUp = null, public bool $autoFailed = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return $this->autoFailed
            ? "The automatic WhatsApp top-up for {$this->wallet} didn’t go through: ".Credits::rand($this->balance).' left'
            : "WhatsApp credit for {$this->wallet} is low: ".Credits::rand($this->balance).' left'.($this->autoTopUp !== null ? '. Topping up '.Credits::rand($this->autoTopUp).' now' : '');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->branded((new MailMessage)->subject($this->sentence()))->line($this->sentence().'.');
        if ($this->autoTopUp === null || $this->autoFailed) {
            $mail->line('Replies to customers keep going; templates and broadcasts stop when credit runs out.')
                ->action('Top up', 'https://'.$this->host.'/settings/credits');
        }

        return $mail;
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'WhatsApp credit', 'body' => $this->sentence(), 'data' => ['type' => 'credits', 'url' => '/settings/credits']];
    }
}
