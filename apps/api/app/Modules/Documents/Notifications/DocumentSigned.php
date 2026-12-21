<?php

declare(strict_types=1);

namespace App\Modules\Documents\Notifications;

use App\Modules\Identity\Contracts\PushMessage;
use App\Support\Mail\BrandsMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Everyone gets the signed copy and the certificate (attached from private storage). */
final class DocumentSigned extends Notification implements PushMessage, ShouldQueue
{
    use BrandsMail;
    use Queueable;

    public function __construct(public string $title, public string $signedPath, public string $certificatePath, public string $disk) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return method_exists($notifiable, 'getKey') ? ['mail', 'push'] : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '', $this->title)) ?: 'document';

        return $this->branded(new MailMessage)
            ->subject("Signed: {$this->title}")
            ->line("Everyone has signed “{$this->title}”. The signed copy and its certificate are attached. Keep them for your records.")
            ->attach(Attachment::fromStorageDisk($this->disk, $this->signedPath)->as("{$name} (signed).pdf")->withMime('application/pdf'))
            ->attach(Attachment::fromStorageDisk($this->disk, $this->certificatePath)->as("{$name} (certificate).pdf")->withMime('application/pdf'));
    }

    public function toPush(object $notifiable): array
    {
        return ['title' => 'Signed', 'body' => 'A document you sent has been signed by everyone', 'data' => ['type' => 'document']];
    }
}
