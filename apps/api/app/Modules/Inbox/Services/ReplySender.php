<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\MailProviders\MailboxNeedsReconnect;
use App\Modules\Inbox\MailProviders\MailProviders;
use App\Modules\Inbox\MailProviders\WhatsAppCloud;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Mail\Message as MailMessage;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Builds the reply as MIME (with threading headers) and hands it to the provider or our mailer. */
final readonly class ReplySender
{
    public function __construct(private MailProviders $providers, private Mailer $mailer, private WhatsAppCloud $whatsapp) {}

    /** Replies waiting to go out; anything else has gone (or may have). */
    private const SENDABLE = ['queued', 'held', 'failed'];

    /**
     * Sends once. The message is claimed ("sending") before the provider is
     * called. If the provider answers with an error, or the connection never
     * opened, it goes back to be tried again. If the call stopped without an
     * answer (a timeout), it stays "sending": the next try can't know whether it
     * went, so it marks it "unsure" for a person to check instead of sending twice.
     * A WhatsApp status that arrives for it (matched by our id) marks it sent.
     *
     * @param  array{name: string, language: string, parameters: list<string>}|null  $template
     */
    public function send(Message $message, ?string $senderName, ?array $template = null): void
    {
        if (Message::query()->whereKey($message->id)->whereIn('delivery', self::SENDABLE)->update(['delivery' => 'sending']) === 0) {
            Message::query()->whereKey($message->id)->where('delivery', 'sending')->update(['delivery' => 'unsure']);

            return;
        }
        $message->delivery = 'sending';
        try {
            $this->deliver($message, $senderName, $template);
        } catch (\Throwable $e) {
            if (self::surelyNotSent($e)) {
                Message::query()->whereKey($message->id)->where('delivery', 'sending')->update(['delivery' => 'queued']);
            }
            throw $e;
        }
    }

    /** The provider answered with an error, or we never reached it: safe to try again. */
    public static function surelyNotSent(\Throwable $e): bool
    {
        return $e instanceof RequestException
            || ($e instanceof ConnectionException && WhatsAppCloud::neverConnected($e))
            || ($e instanceof TransportExceptionInterface && str_contains(strtolower($e->getMessage()), 'could not be established'));
    }

    /** @param array{name: string, language: string, parameters: list<string>}|null $template */
    private function deliver(Message $message, ?string $senderName, ?array $template): void
    {
        $conversation = Conversation::query()->with('mailbox')->findOrFail($message->conversation_id);
        $mailbox = $conversation->mailbox ?? throw new \LogicException('Conversation without a mailbox.');

        if ($mailbox->isWhatsApp()) {
            $to = ltrim((string) $conversation->contact_phone, '+');
            try {
                $external = $template !== null
                    ? $this->whatsapp->sendTemplate($mailbox, $to, $template['name'], $template['language'], $template['parameters'], [], $message->id)
                    : $this->whatsapp->sendText($mailbox, $to, (string) $message->text_body, $message->id);
            } catch (MailboxNeedsReconnect) {
                $mailbox->forceFill(['status' => Mailbox::STATUS_NEEDS_RECONNECT, 'last_error' => 'WhatsApp stopped accepting our access. Connect the number again.'])->save();
                $message->forceFill(['delivery' => 'failed'])->save();

                return;
            }
            $message->forceFill(['delivery' => 'sent', 'external_id' => $external])->save();

            return;
        }
        $html = $this->html($message->text_body ?? '', $senderName);

        if ($mailbox->isConnected()) {
            $email = (new Email)
                ->from(new Address($mailbox->address, (string) $message->from_name))
                ->subject($message->subject)
                ->text($message->text_body ?? '')
                ->html($html);
            $this->recipients($email, $message);
            $this->threading($email, $message);
            try {
                $external = $this->providers->get($mailbox->kind)->send($mailbox, $email->toString(), $conversation->thread_key);
            } catch (MailboxNeedsReconnect) {
                $mailbox->forceFill(['status' => Mailbox::STATUS_NEEDS_RECONNECT, 'last_error' => 'The mailbox stopped accepting our access. Connect it again.'])->save();
                $message->forceFill(['delivery' => 'failed'])->save();

                return;
            }
            $message->forceFill(['delivery' => 'sent', 'external_id' => $external])->save();

            return;
        }

        // Forwarding address: our own sender, answers go back to the company's address.
        $replyTo = $mailbox->public_address ?? $mailbox->address;
        $this->mailer->send([], [], function (MailMessage $mail) use ($message, $html, $replyTo): void {
            $email = $mail->getSymfonyMessage();
            $email->from(new Address((string) config('mail.from.address'), (string) $message->from_name))
                ->replyTo(new Address($replyTo, (string) $message->from_name))
                ->subject($message->subject)
                ->text($message->text_body ?? '')
                ->html($html);
            $this->recipients($email, $message);
            $this->threading($email, $message);
        });
        $message->forceFill(['delivery' => 'sent'])->save();
    }

    private function recipients(Email $email, Message $message): void
    {
        foreach ($message->to as $to) {
            $email->addTo(new Address($to['email'], (string) ($to['name'] ?? '')));
        }
        foreach ($message->cc as $cc) {
            $email->addCc(new Address($cc['email']));
        }
    }

    private function threading(Email $email, Message $message): void
    {
        $headers = $email->getHeaders();
        if ($message->message_id !== null) {
            $headers->addIdHeader('Message-ID', $message->message_id);
        }
        if ($message->in_reply_to !== null) {
            $headers->addIdHeader('In-Reply-To', $message->in_reply_to);
        }
        if ($message->references !== null) {
            $headers->addIdHeader('References', array_values(array_filter(explode(' ', $message->references))));
        }
    }

    private function html(string $text, ?string $senderName): string
    {
        $body = nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $sign = $senderName !== null ? '<p style="color:#555">— '.htmlspecialchars($senderName, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>' : '';

        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5">'.$body.$sign.'</div>';
    }
}
