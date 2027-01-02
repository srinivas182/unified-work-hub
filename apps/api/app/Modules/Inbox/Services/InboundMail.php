<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Inbox\Data\ParsedEmail;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Inbox\Jobs\RescanAttachment;
use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Notifications\NewEmailOnYourConversation;
use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores an incoming email in its shared inbox (runs in the mailbox's tenant
 * context). Threading, in order: the email answers one we have
 * (In-Reply-To / References), the provider says it's the same thread, or it
 * starts a new conversation. The same email arriving twice is stored once.
 */
final readonly class InboundMail
{
    public function __construct(
        private MailParser $parser,
        private HtmlCleaner $cleaner,
        private People $people,
        private InboxLinks $links,
        private Organisations $organisations,
        private MailSafety $safety,
        private AttachmentGuard $guard,
        private SpamGuard $spam,
    ) {}

    public function receive(Mailbox $mailbox, string $raw, ?string $threadKey = null, ?string $externalId = null): ?Message
    {
        $email = $this->parser->parse($raw);
        if ($email->fromEmail === '') {
            return null; // nothing to answer: not worth an inbox entry
        }
        if ($email->messageId !== null && Message::query()->where('mailbox_id', $mailbox->id)->where('message_id', $email->messageId)->exists()) {
            return null;
        }

        // Sprint 54B: phishing warnings, worked out before storing.
        $own = array_values(array_unique(array_filter([MailSafety::domainOf($mailbox->address), MailSafety::domainOf((string) $mailbox->public_address)])));
        $warnings = $this->safety->assess($email, $own);
        // Sprint 57G: blocked senders and floods are dropped; suspicious email goes to Possible spam.
        $spam = $this->spam->check($mailbox, $email, $own);
        if ($spam['verdict'] === SpamGuard::DROP) {
            Log::info('inbox.inbound.dropped', ['reason' => $spam['reason'], 'mailbox' => $mailbox->id]);

            return null;
        }
        $isSpam = $spam['verdict'] === SpamGuard::SPAM;
        if ($isSpam && $spam['reason'] !== null && ! (str_starts_with($spam['reason'], 'This email failed') && in_array('sender_checks', array_column($warnings, 'kind'), true))) {
            $warnings[] = ['kind' => 'possible_spam', 'text' => $spam['reason']];
        }
        // Sprint 54C: attachments are checked for malware before they're stored.
        $verdicts = $this->scanAttachments($email);

        try {
            [$message, $conversation, $isNew, $notify] = DB::transaction(function () use ($mailbox, $email, $threadKey, $externalId, $warnings, $verdicts, $isSpam): array {
                $conversation = $this->findConversation($mailbox, $email, $threadKey);
                $isNew = $conversation === null;
                $conversation ??= Conversation::create([
                    'company_id' => $mailbox->company_id,
                    'mailbox_id' => $mailbox->id,
                    'subject' => $this->subject($email->subject),
                    'status' => $isSpam ? 'spam' : 'open',
                    'thread_key' => $threadKey,
                    'contact_email' => $email->fromEmail,
                    'contact_name' => $email->fromName,
                ]);

                $html = $this->cleaner->clean($email->html);
                $text = $email->text ?? $this->cleaner->text($html);
                $message = Message::create([
                    'company_id' => $conversation->company_id,
                    'conversation_id' => $conversation->id,
                    'mailbox_id' => $mailbox->id,
                    'direction' => 'in',
                    'message_id' => $email->messageId,
                    'in_reply_to' => $email->inReplyTo,
                    'references' => $email->references === [] ? null : implode(' ', $email->references),
                    'external_id' => $externalId,
                    'from_email' => $email->fromEmail,
                    'from_name' => $email->fromName,
                    'to' => $email->to,
                    'cc' => $email->cc,
                    'subject' => $email->subject,
                    'text_body' => $text,
                    'html_body' => $html,
                    'snippet' => $this->snippet($text),
                    'delivery' => 'received',
                    'sent_at' => $email->date,
                    'safety' => $warnings === [] ? null : $warnings,
                ]);
                $this->storeAttachments($mailbox, $message, $email, $verdicts);

                // A reply from the customer brings a closed or waiting conversation back.
                // Possible spam stays there until someone says it isn't (57G).
                $reopen = ! $isNew && ! $email->automated && ! in_array($conversation->status, ['open', 'spam'], true);
                $conversation->forceFill([
                    'status' => $reopen ? 'open' : $conversation->status,
                    'thread_key' => $conversation->thread_key ?? $threadKey,
                    'message_count' => $conversation->message_count + 1,
                    'last_message_at' => max($conversation->last_message_at ?? $email->date, $email->date),
                ])->save();

                return [$message, $conversation, $isNew, ! $isNew && $conversation->assignee_id !== null && ! $email->automated && $conversation->status !== 'spam'];
            });
        } catch (UniqueConstraintViolationException) {
            // Already saved: the provider sent it twice (Meta retries in parallel). Insert-or-ignore.
            return null;
        }

        broadcast(new InboxChanged($conversation->company_id, $conversation->id));
        if ($conversation->status === 'spam') {
            return $message; // no alerts or automations for Possible spam
        }
        MessageReceived::dispatch($mailbox->group_id, $mailbox->company_id, $conversation->id, $message->id, $isNew, $conversation->job_id, $conversation->job_company_id, $conversation->subject);

        if ($notify && $conversation->assignee_id !== null) {
            $this->people->notify([$conversation->assignee_id], (new NewEmailOnYourConversation(
                $conversation->subject,
                $email->fromName ?? $email->fromEmail,
                $this->links->conversation($conversation),
            ))->withBrand($this->organisations->mailBrand($conversation->company_id)));
        }

        return $message;
    }

    private function findConversation(Mailbox $mailbox, ParsedEmail $email, ?string $threadKey): ?Conversation
    {
        $ids = array_values(array_unique(array_filter([$email->inReplyTo, ...array_reverse($email->references)])));
        if ($ids !== []) {
            $known = Message::query()->where('mailbox_id', $mailbox->id)->whereIn('message_id', $ids)
                ->latest('sent_at')->value('conversation_id');
            if (is_string($known)) {
                return Conversation::query()->lockForUpdate()->find($known);
            }
        }
        if ($threadKey !== null) {
            return Conversation::query()->where('mailbox_id', $mailbox->id)->where('thread_key', $threadKey)->lockForUpdate()->first();
        }

        return null;
    }

    /**
     * Each attachment's malware verdict, by position (Sprint 54C).
     *
     * @return array<int, array{status: string, threat: string|null}|null>
     */
    private function scanAttachments(ParsedEmail $email): array
    {
        $out = [];
        foreach (array_slice($email->attachments, 0, 50, true) as $i => $file) {
            $out[$i] = $this->guard->verdict($file['content']);
        }

        return $out;
    }

    /** @param array<int, array{status: string, threat: string|null}|null> $verdicts */
    private function storeAttachments(Mailbox $mailbox, Message $message, ParsedEmail $email, array $verdicts): void
    {
        $disk = Storage::disk((string) config('uwh.inbox.attachments_disk'));
        $limit = (int) config('uwh.inbox.max_message_mb') * 1024 * 1024;
        foreach (array_slice($email->attachments, 0, 50, true) as $i => $file) {
            $size = strlen($file['content']);
            if ($size > $limit) {
                continue;
            }
            $verdict = $verdicts[$i] ?? null;
            $path = '';
            if (($verdict['status'] ?? null) !== 'infected') { // an infected file is never stored, only noted
                $path = "inbox/{$mailbox->group_id}/{$message->id}/".Str::uuid7()->toString();
                $disk->put($path, $file['content']);
            }
            $attachment = Attachment::create([
                'company_id' => $message->company_id,
                'message_id' => $message->id,
                'name' => $file['name'],
                'mime' => mb_substr($file['mime'], 0, 120),
                'size' => $size,
                'path' => $path,
                'scan_status' => $verdict['status'] ?? null,
                'threat' => $verdict['threat'] ?? null,
            ]);
            if ($attachment->scan_status === 'pending') {
                RescanAttachment::dispatch($mailbox->group_id, $message->company_id, $attachment->id)->delay(now()->addSeconds(RescanAttachment::DELAY_SECONDS))->afterCommit();
            }
        }
    }

    private function subject(string $subject): string
    {
        return $subject !== '' ? $subject : '(no subject)';
    }

    private function snippet(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $line = trim((string) preg_replace('/\s+/u', ' ', $text));

        return $line !== '' ? mb_substr($line, 0, 200) : null;
    }
}
