<?php

declare(strict_types=1);

namespace App\Modules\Stock\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Running low: what to buy, or a van to fill from the store (Sprint 40B). Names only, no values. */
final class StockNews extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /** @param list<string> $names */
    public function __construct(public string $kind, public array $names, public ?string $place, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        $what = count($this->names) === 1 ? $this->names[0] : count($this->names).' items';

        return $this->kind === 'fill'
            ? "Fill {$this->place}: {$what} running low"
            : "Running low: {$what}";
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->sentence());
        $mail->line($this->kind === 'fill'
            ? "These are running low in {$this->place}. Take them from the store on your next visit:"
            : 'These have reached their reorder level. One tap asks to buy them from their usual supplier:');
        foreach (array_slice($this->names, 0, 12) as $name) {
            $mail->line('• '.$name);
        }

        return $this->branded($mail->action($this->kind === 'fill' ? 'See what to take' : 'Reorder', $this->url));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Stock', 'body' => $this->sentence(), 'data' => ['type' => 'stock', 'url' => $this->url]];
    }
}
