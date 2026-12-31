<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Credits\Contracts\WhatsAppCredits;
use App\Modules\Inbox\Events\ReplySent;
use App\Modules\Inbox\Jobs\SendReply;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Replying from the hub. The reply is saved at once (so the team sees it)
 * and sent in the background: from the real mailbox when it is connected,
 * otherwise from the platform's address with Reply-To set to the company's
 * own address, so the customer's answer comes back to the same inbox.
 */
final readonly class Replies
{
    public function __construct(
        private InboxAccess $access,
        private Organisations $organisations,
        private Conversations $conversations,
        private AuditTrail $audit,
        private AuthFactory $auth,
        private WhatsAppCredits $credits,
    ) {}

    /**
     * @param  list<string>  $cc
     * @param  string|null  $seenMessageId  The newest message the person saw; if the customer wrote since, ask before sending.
     */
    public function reply(Conversation $conversation, string $body, array $cc, ?string $seenMessageId, bool $sendAnyway, ?string $status, bool $checkAccess = true): Message
    {
        $message = $this->deliver($conversation, $body, $cc, $seenMessageId, $sendAnyway, $status, $checkAccess);
        // A person's reply on a conversation linked to a job: the Service desk shows it on the ticket (Sprint 26-0).
        if ($checkAccess && $conversation->job_id !== null) {
            $id = $this->auth->guard()->id();
            ReplySent::dispatch($conversation->group_id, $conversation->id, $message->id, $conversation->job_id, is_string($id) ? $id : null);
        }

        return $message;
    }

    /**
     * A new email from the Inbox (Sprint 57D): a conversation of its own, sent like a reply
     * (Brevo through the platform address with the company's Reply-To, or the connected mailbox).
     *
     * @param  list<string>  $cc
     */
    public function compose(string $mailboxId, string $to, ?string $toName, string $subject, string $body, array $cc): Conversation
    {
        $mailbox = $this->access->visible(Mailbox::query(), Permissions::REPLY)->whereKey($mailboxId)->first()
            ?? Mailbox::query()->whereKey($mailboxId)->whereNull('company_id')->first();
        if ($mailbox === null || $mailbox->isWhatsApp()) {
            throw new ProblemException(422, 'unknown-mailbox', 'Choose an email address', 'Choose one of your email addresses to send from.');
        }
        $this->access->assert(Permissions::REPLY, $mailbox->company_id, 'You can’t send emails from this address.');
        $conversation = Conversation::create([
            'company_id' => $mailbox->company_id,
            'mailbox_id' => $mailbox->id,
            'subject' => mb_substr($subject, 0, 300),
            'status' => 'waiting',
            'assignee_id' => $this->access->userId(),
            'contact_email' => strtolower($to),
            'contact_name' => $toName,
            'channel' => 'email',
            'message_count' => 0,
            'last_message_at' => now(),
        ]);
        $this->deliver($conversation, $body, $cc, null, true, 'waiting', false, true);

        return $conversation->refresh();
    }

    /** @param list<string> $cc */
    private function deliver(Conversation $conversation, string $body, array $cc, ?string $seenMessageId, bool $sendAnyway, ?string $status, bool $checkAccess, bool $fresh = false): Message
    {
        if ($checkAccess) {
            $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t reply to these emails.');
        }
        $mailbox = $conversation->mailbox ?? throw new \LogicException('Conversation without a mailbox.');
        if ($mailbox->status === Mailbox::STATUS_DISCONNECTED || $mailbox->status === Mailbox::STATUS_NEEDS_RECONNECT) {
            throw new ProblemException(409, 'mailbox-unavailable', 'Can’t send from this mailbox', 'This mailbox needs to be connected again before replies can go out.');
        }
        if ($mailbox->isWhatsApp()) {
            $this->assertWindowOpen($conversation);
        } elseif ($conversation->contact_email === null) {
            throw new ProblemException(422, 'no-recipient', 'Nobody to reply to', 'This email has no sender address to reply to.');
        }

        $this->assertNothingNew($conversation, $seenMessageId, $sendAnyway);
        if ($mailbox->isWhatsApp()) {
            return $this->queueWhatsApp($conversation, $mailbox, 'text', $body, null, $status);
        }
        $latestIn = $conversation->messages()->where('direction', 'in')->orderByDesc('sent_at')->orderByDesc('created_at')->first();

        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $brand = $conversation->company_id !== null ? ($group->companies[$conversation->company_id] ?? $group->name) : $group->name;
        $references = trim(($latestIn->references ?? '').' '.($latestIn->message_id ?? ''));
        $subject = $fresh || preg_match('/^\s*re:/i', $conversation->subject) === 1 ? $conversation->subject : 'Re: '.$conversation->subject;
        $fromEmail = $mailbox->isConnected() ? $mailbox->address : (string) config('mail.from.address');

        $message = DB::transaction(function () use ($conversation, $mailbox, $body, $cc, $status, $latestIn, $references, $subject, $brand, $fromEmail): Message {
            $message = Message::create([
                'company_id' => $conversation->company_id,
                'conversation_id' => $conversation->id,
                'mailbox_id' => $mailbox->id,
                'direction' => 'out',
                'message_id' => Str::uuid7()->toString().'@'.config('uwh.inbox.inbound_domain'),
                'in_reply_to' => $latestIn?->message_id,
                'references' => $references !== '' ? mb_substr($references, -4000) : null,
                'from_email' => $fromEmail,
                'from_name' => $brand,
                'to' => [['email' => $conversation->contact_email, 'name' => $conversation->contact_name]],
                'cc' => array_map(fn (string $e): array => ['email' => strtolower($e), 'name' => null], $cc),
                'subject' => $subject,
                'text_body' => $body,
                'html_body' => null,
                'snippet' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $body)), 0, 200),
                'sent_by' => $this->access->userId(),
                'delivery' => 'queued',
                'sent_at' => now(),
            ]);
            $conversation->forceFill([
                'status' => $status ?? ($conversation->status === 'closed' ? 'closed' : 'waiting'),
                'assignee_id' => $conversation->assignee_id ?? $this->access->userId(),
                'message_count' => $conversation->message_count + 1,
                'last_message_at' => now(),
            ])->save();
            $this->audit->record('inbox.conversation.replied', 'conversation', $conversation->id, $conversation->company_id, ['after' => ['to' => $conversation->contact_email]]);

            return $message;
        });

        SendReply::dispatch($conversation->group_id, $conversation->company_id, $message->id, $this->conversations->userName());

        return $message;
    }

    /**
     * WhatsApp: sends an approved template (any time, also after the 24-hour window).
     *
     * @param  list<string>  $parameters
     */
    public function template(Conversation $conversation, string $name, string $language, array $parameters, string $body, ?string $status, bool $checkAccess = true): Message
    {
        if ($checkAccess) {
            $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t reply to these messages.');
        }
        $mailbox = $conversation->mailbox ?? throw new \LogicException('Conversation without a mailbox.');
        if (! $mailbox->isWhatsApp()) {
            throw new ProblemException(422, 'not-whatsapp', 'Only for WhatsApp', 'Templates are for WhatsApp conversations.');
        }
        if ($mailbox->status !== Mailbox::STATUS_ACTIVE) {
            throw new ProblemException(409, 'mailbox-unavailable', 'Can’t send from this number', 'This WhatsApp number needs to be connected again before messages can go out.');
        }

        return $this->queueWhatsApp($conversation, $mailbox, 'template', self::render($body, $parameters), ['name' => $name, 'language' => $language, 'parameters' => $parameters], $status);
    }

    /**
     * Fills {{1}}, {{2}}… with the values given.
     *
     * @param  list<string>  $parameters
     */
    public static function render(string $body, array $parameters): string
    {
        return (string) preg_replace_callback('/\{\{(\d+)\}\}/', fn (array $m): string => $parameters[(int) $m[1] - 1] ?? $m[0], $body);
    }

    private function assertWindowOpen(Conversation $conversation): void
    {
        if ($conversation->window_closes_at === null || $conversation->window_closes_at->isPast()) {
            throw new ProblemException(409, 'window-closed', 'Use a template', 'It’s more than 24 hours since they last wrote, so WhatsApp only allows an approved template. Choose one to send.');
        }
    }

    private function assertNothingNew(Conversation $conversation, ?string $seenMessageId, bool $sendAnyway): void
    {
        $latest = $conversation->messages()->orderByDesc('sent_at')->orderByDesc('created_at')->first();
        // Collision check: someone else replied, or the customer wrote, after the person opened it.
        if (! $sendAnyway && $seenMessageId !== null && $latest !== null && $latest->id !== $seenMessageId) {
            throw new ProblemException(409, 'new-message', 'There’s something new', $latest->direction === 'in'
                ? 'The customer wrote again while you were typing. Read it, then send.'
                : 'Someone on your team replied while you were typing. Read it, then send.');
        }
    }

    /** @param array{name: string, language: string, parameters: list<string>}|null $template */
    private function queueWhatsApp(Conversation $conversation, Mailbox $mailbox, string $kind, string $body, ?array $template, ?string $status): Message
    {
        if ($template !== null) {
            // Say so now, not after a failed send: a template needs credit (Sprint 29D).
            $this->credits->assertCanSendTemplate($conversation->company_id, (string) $conversation->contact_phone);
        }
        $userId = $this->access->userIdOrNull();
        $message = DB::transaction(function () use ($conversation, $mailbox, $kind, $body, $status, $userId): Message {
            $message = Message::create([
                'company_id' => $conversation->company_id,
                'conversation_id' => $conversation->id,
                'mailbox_id' => $mailbox->id,
                'direction' => 'out',
                'kind' => $kind,
                'from_phone' => $mailbox->address,
                'from_name' => $mailbox->name,
                'to' => [],
                'cc' => [],
                'subject' => $conversation->subject,
                'text_body' => $body,
                'snippet' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $body)), 0, 200),
                'sent_by' => $userId,
                'delivery' => 'queued',
                'sent_at' => now(),
            ]);
            $conversation->forceFill([
                'status' => $status ?? ($conversation->status === 'closed' ? 'closed' : 'waiting'),
                'assignee_id' => $conversation->assignee_id ?? $userId,
                'message_count' => $conversation->message_count + 1,
                'last_message_at' => now(),
            ])->save();
            $this->audit->record('inbox.conversation.replied', 'conversation', $conversation->id, $conversation->company_id, ['after' => ['to' => $conversation->contact_phone, 'kind' => $kind]]);

            return $message;
        });
        SendReply::dispatch($conversation->group_id, $conversation->company_id, $message->id, $this->conversations->userName(), $template);

        return $message;
    }
}
