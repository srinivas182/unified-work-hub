<?php

declare(strict_types=1);

namespace App\Modules\Setup\Notifications;

use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One short getting-started tip, about the next thing not yet done (Sprint
 * 29B). Always ends with a way to stop the tips.
 */
final class GettingStartedTip extends Notification implements ShouldQueue
{
    use BrandsMail;
    use Queueable;

    /**
     * @param  'hub'|'step'|'days-left'|'ended'  $kind
     * @param  array<string, mixed>  $steps  what FirstSteps::steps() returned
     * @param  array<string, mixed>|null  $step  the step this tip is about
     */
    public function __construct(
        public string $kind,
        public string $host,
        public ?string $package,
        public array $steps,
        public ?int $daysLeft = null,
        public ?array $step = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function subject(): string
    {
        return match ($this->kind) {
            'hub' => 'Your hub is ready to check',
            'days-left' => match ($this->daysLeft) {
                0 => 'Your free trial ends today',
                1 => 'Your free trial ends tomorrow',
                default => "{$this->daysLeft} days left in your free trial",
            },
            'ended' => 'Your free trial has ended: your work is safe',
            default => 'Next: '.lcfirst((string) ($this->step['label'] ?? 'your next step')),
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $done = (int) ($this->steps['done'] ?? 0);
        $total = (int) ($this->steps['total'] ?? 0);
        $mail = $this->branded((new MailMessage)->subject($this->subject()));
        $mail = match ($this->kind) {
            'hub' => $mail->line('We built your hub from what you told us at sign-up: your words, job forms and a few starter workflows.')
                ->line('Nothing changes until you look and say yes. It takes about two minutes.')
                ->action('Check my hub', $this->url('/setup', ['from' => 'sign-up'])),
            'days-left' => $mail->line("You’ve done {$done} of {$total} getting-started steps.")
                ->line('Keep everything you’ve set up by choosing a package. No card was needed for the trial, and nothing is charged until you choose.')
                ->action('Choose a package', $this->url('/settings/modules')),
            'ended' => $mail->line('Your free trial has ended. Everything you added is still here.')
                ->line('Some parts are locked until you choose a package; you can still see your work.')
                ->action('Choose a package', $this->url('/settings/modules')),
            default => $mail->line("You’ve done {$done} of {$total} getting-started steps. This one takes a couple of minutes.")
                ->action((string) ($this->step['label'] ?? 'Open'), $this->url((string) ($this->step['link'] ?? '/'))),
        };

        return $mail->line('Don’t want these tips? [Stop them]('.$this->url('/', ['tips' => 'off']).').');
    }

    /** @param  array<string, string>  $query */
    private function url(string $path, array $query = []): string
    {
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return $scheme.'://'.$this->host.(is_numeric($port) ? ':'.$port : '').'/'.ltrim($path, '/').($query === [] ? '' : '?'.http_build_query($query));
    }
}
