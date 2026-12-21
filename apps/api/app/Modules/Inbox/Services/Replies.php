<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Inbox\Jobs\SendReply;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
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
    ) {}

    /**
     * @param  list<string>  $cc
     * @param  string|null  $seenMessageId  The newest message the person saw; if the customer wrote since, ask before sending.
     */
    public function reply(Conversation $conversation, string $body, array $cc, ?string $seenMessageId, bool $sendAnyway, ?string $status): Message
    {
        $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t reply to these emails.');
        $mailbox = $conversation->mailbox ?? throw new \LogicException('Conversation without a mailbox.');
        if ($mailbox->status === Mailbox::STATUS_DISCONNECTED || $mailbox->status === Mailbox::STATUS_NEEDS_RECONNECT) {
            throw new ProblemException(409, 'mailbox-unavailable', 'Can’t send from this mailbox', 'This mailbox needs to be connected again before replies can go out.');
        }
        if ($conversation->contact_email === null) {
            throw new ProblemException(422, 'no-recipient', 'Nobody to reply to', 'This email has no sender address to reply to.');
        }

        $latestIn = $conversation->messages()->where('direction', 'in')->orderByDesc('sent_at')->orderByDesc('created_at')->first();
        $latest = $conversation->messages()->orderByDesc('sent_at')->orderByDesc('created_at')->first();
        // Collision check: someone else replied, or the customer wrote, after the person opened the email.
        if (! $sendAnyway && $seenMessageId !== null && $latest !== null && $latest->id !== $seenMessageId) {
            throw new ProblemException(409, 'new-message', 'There’s something new', $latest->direction === 'in'
                ? 'The customer wrote again while you were typing. Read it, then send.'
                : 'Someone on your team replied while you were typing. Read it, then send.');
        }

        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $brand = $conversation->company_id !== null ? ($group->companies[$conversation->company_id] ?? $group->name) : $group->name;
        $references = trim(($latestIn->references ?? '').' '.($latestIn->message_id ?? ''));
        $subject = preg_match('/^\s*re:/i', $conversation->subject) === 1 ? $conversation->subject : 'Re: '.$conversation->subject;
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
}
