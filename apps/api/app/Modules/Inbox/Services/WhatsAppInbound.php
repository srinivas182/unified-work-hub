<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Credits\Contracts\WhatsAppCredits;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Inbox\Events\WhatsAppActionPressed;
use App\Modules\Inbox\Jobs\FetchWhatsAppMedia;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Notifications\NewEmailOnYourConversation;
use App\Modules\Organisation\Contracts\Organisations;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Handles WhatsApp webhooks for this workspace (signature already checked):
 * customer messages into the shared inbox, and delivery statuses for
 * replies. One conversation per customer per number, reopened when they
 * write again; each message re-opens the 24-hour reply window.
 */
final readonly class WhatsAppInbound
{
    private const DELIVERY_ORDER = ['queued' => 0, 'sending' => 0, 'unsure' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    public function __construct(
        private People $people,
        private InboxLinks $links,
        private Organisations $organisations,
        private WhatsAppCredits $credits,
    ) {}

    /** @param array<string, mixed> $payload */
    public function handle(array $payload): void
    {
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                if (($change['field'] ?? '') !== 'messages') {
                    continue;
                }
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                $mailbox = $phoneNumberId === '' ? null : Mailbox::query()
                    ->where('kind', Mailbox::KIND_WHATSAPP)->where('external_id', $phoneNumberId)->first();
                if ($mailbox === null || $mailbox->status !== Mailbox::STATUS_ACTIVE) {
                    continue;
                }
                $names = [];
                foreach ((array) ($value['contacts'] ?? []) as $contact) {
                    $names[(string) ($contact['wa_id'] ?? '')] = $contact['profile']['name'] ?? null;
                }
                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $this->receive($mailbox, (array) $message, $names);
                }
                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $this->status($mailbox, (array) $status);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, string|null>  $names
     */
    private function receive(Mailbox $mailbox, array $m, array $names): void
    {
        $wamid = (string) ($m['id'] ?? '');
        $from = preg_replace('/\D/', '', (string) ($m['from'] ?? '')) ?? '';
        if ($wamid === '' || $from === '' || Message::query()->where('mailbox_id', $mailbox->id)->where('external_id', $wamid)->exists()) {
            return;
        }
        // A button on one of our own action messages (an approval, say): handled by
        // the module that sent it, never shown in the inbox as a customer message.
        $action = (string) ($m['button']['payload'] ?? $m['interactive']['button_reply']['id'] ?? '');
        if (str_starts_with($action, WhatsAppActionPressed::PREFIX)) {
            WhatsAppActionPressed::dispatch($mailbox->group_id, $mailbox->company_id, '+'.$from, $action);

            return;
        }
        [$kind, $text, $media] = $this->content($m);
        $sentAt = isset($m['timestamp']) && ctype_digit((string) $m['timestamp'])
            ? CarbonImmutable::createFromTimestampUTC((int) $m['timestamp'])
            : CarbonImmutable::now();
        if ($sentAt->isFuture()) {
            $sentAt = CarbonImmutable::now();
        }
        $name = isset($names[$from]) && is_string($names[$from]) ? mb_substr($names[$from], 0, 120) : null;
        $phone = '+'.$from;

        try {
            [$message, $conversation, $isNew, $notify] = DB::transaction(function () use ($mailbox, $wamid, $from, $phone, $name, $kind, $text, $sentAt): array {
                $conversation = Conversation::query()->where('mailbox_id', $mailbox->id)->where('thread_key', $from)
                    ->latest('last_message_at')->lockForUpdate()->first();
                $isNew = $conversation === null;
                $conversation ??= Conversation::create([
                    'company_id' => $mailbox->company_id,
                    'mailbox_id' => $mailbox->id,
                    'channel' => 'whatsapp',
                    'subject' => $this->subject($text, $name ?? $phone),
                    'status' => 'open',
                    'thread_key' => $from,
                    'contact_phone' => $phone,
                    'contact_name' => $name,
                ]);
                $message = Message::create([
                    'company_id' => $conversation->company_id,
                    'conversation_id' => $conversation->id,
                    'mailbox_id' => $mailbox->id,
                    'direction' => 'in',
                    'kind' => $kind,
                    'external_id' => $wamid,
                    'from_phone' => $phone,
                    'from_name' => $name,
                    'to' => [],
                    'cc' => [],
                    'subject' => $conversation->subject,
                    'text_body' => $text,
                    'snippet' => $text !== null ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 200) : null,
                    'delivery' => 'received',
                    'sent_at' => $sentAt,
                ]);
                $reopen = ! $isNew && $conversation->status !== 'open';
                $conversation->forceFill([
                    'status' => 'open',
                    'contact_name' => $conversation->contact_name ?? $name,
                    'message_count' => $conversation->message_count + 1,
                    'last_message_at' => $sentAt,
                    'window_closes_at' => $sentAt->addHours((int) config('uwh.inbox.whatsapp.window_hours', 24)),
                ])->save();

                return [$message, $conversation, $isNew, ! $isNew && $conversation->assignee_id !== null && $reopen];
            });
        } catch (UniqueConstraintViolationException) {
            // Already saved: the provider sent it twice (Meta retries in parallel). Insert-or-ignore.
            return;
        }

        if ($media !== null) {
            FetchWhatsAppMedia::dispatch($mailbox->group_id, $mailbox->company_id, $message->id, $media['id'], $media['name'])->afterCommit();
        }
        broadcast(new InboxChanged($conversation->company_id, $conversation->id));
        MessageReceived::dispatch($mailbox->group_id, $mailbox->company_id, $conversation->id, $message->id, $isNew, $conversation->job_id, $conversation->job_company_id, $conversation->subject, 'whatsapp');

        if ($notify && $conversation->assignee_id !== null) {
            $this->people->notify([$conversation->assignee_id], (new NewEmailOnYourConversation(
                $conversation->subject,
                $name ?? $phone,
                $this->links->conversation($conversation),
            ))->withBrand($this->organisations->mailBrand($conversation->company_id)));
        }
    }

    /**
     * Text to show, and a media file to fetch if there is one.
     *
     * @param  array<string, mixed>  $m
     * @return array{0: string, 1: string|null, 2: array{id: string, name: string}|null}
     */
    private function content(array $m): array
    {
        $type = (string) ($m['type'] ?? 'unsupported');

        return match ($type) {
            'text' => ['text', mb_substr((string) ($m['text']['body'] ?? ''), 0, 10000), null],
            'button' => ['text', (string) ($m['button']['text'] ?? ''), null],
            'interactive' => ['text', (string) ($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? ''), null],
            'image', 'document', 'audio', 'video', 'sticker' => [
                $type === 'sticker' ? 'image' : $type,
                isset($m[$type]['caption']) ? mb_substr((string) $m[$type]['caption'], 0, 3000) : null,
                isset($m[$type]['id']) ? ['id' => (string) $m[$type]['id'], 'name' => (string) ($m[$type]['filename'] ?? $type)] : null,
            ],
            'location' => ['location', trim(sprintf('Location: %s %s (%s, %s)',
                (string) ($m['location']['name'] ?? ''), (string) ($m['location']['address'] ?? ''),
                (string) ($m['location']['latitude'] ?? ''), (string) ($m['location']['longitude'] ?? ''))), null],
            default => ['unsupported', 'This message type can’t be shown here yet. Open WhatsApp on the phone to see it.', null],
        };
    }

    /** @param array<string, mixed> $s */
    private function status(Mailbox $mailbox, array $s): void
    {
        // Meta's own pricing on the status: charged once per message, by the category Meta bills (Sprint 29D).
        $pricing = is_array($s['pricing'] ?? null) ? $s['pricing'] : null;
        if ($pricing !== null && in_array($s['status'] ?? '', ['sent', 'delivered'], true)) {
            $this->credits->charge($mailbox->company_id, (string) $mailbox->external_id, (string) ($s['id'] ?? ''), strtolower((string) ($pricing['category'] ?? 'marketing')),
                ($pricing['billable'] ?? true) !== false, (string) ($s['recipient_id'] ?? ''));
        }
        $message = Message::query()->where('mailbox_id', $mailbox->id)->where('external_id', (string) ($s['id'] ?? ''))->first();
        $status = (string) ($s['status'] ?? '');
        $ours = (string) ($s['biz_opaque_callback_data'] ?? '');
        if ($message === null && Str::isUuid($ours) && (string) ($s['id'] ?? '') !== '') {
            // Our send's answer got lost (a timeout) but Meta did send it: this is how we find out.
            $message = Message::query()->where('mailbox_id', $mailbox->id)->whereKey($ours)->where('direction', 'out')->whereNull('external_id')->first();
            $message?->forceFill(['external_id' => (string) $s['id']] + (in_array($message->delivery, ['sending', 'unsure', 'failed', 'queued'], true) ? ['delivery' => 'sent'] : []))->save();
        }
        if ($message === null) {
            return;
        }
        if ($status === 'failed') {
            $message->forceFill(['delivery' => 'failed'])->save();
        } elseif (isset(self::DELIVERY_ORDER[$status]) && self::DELIVERY_ORDER[$status] > (self::DELIVERY_ORDER[$message->delivery] ?? -1)) {
            $message->forceFill(['delivery' => $status])->save(); // never go backwards (webhooks arrive out of order)
        } else {
            return;
        }
        broadcast(new InboxChanged($message->company_id, $message->conversation_id));
    }

    private function subject(?string $text, string $who): string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', (string) $text));

        return $line !== '' ? mb_strimwidth($line, 0, 80, '…') : "WhatsApp from {$who}";
    }
}
