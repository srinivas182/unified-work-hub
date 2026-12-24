<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** An idea you asked for or voted on moved on: planned, being built, live or not now (Sprint 30C). */
final class IdeaAnswered extends Notification implements PushMessage, ShouldQueue
{
    use Queueable;

    public function __construct(public string $title, public string $status, public ?string $reply, public string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'push'];
    }

    public function sentence(): string
    {
        return match ($this->status) {
            'planned' => "“{$this->title}” is planned",
            'working' => "We’re building “{$this->title}”",
            'done' => "“{$this->title}” is live",
            'declined' => "“{$this->title}”: not for now",
            default => "News on “{$this->title}”",
        };
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->sentence())->line($this->sentence().'. You asked for it or voted for it.');
        if ($this->reply !== null && $this->reply !== '') {
            $mail->line($this->reply);
        }

        return $mail->action('See the idea board', $this->url);
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Ideas', 'body' => $this->sentence(), 'data' => ['type' => 'idea', 'url' => '/ideas']];
    }
}
