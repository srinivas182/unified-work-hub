<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Desk\Contracts\Tickets;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Broadcasts\InboxChanged;
use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Notifications\ConversationAssignedToYou;
use App\Modules\Inbox\Permissions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Sales\Contracts\Leads;
use App\Modules\Work\Contracts\JobRef;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Working the shared inbox: list, open, give to someone, change status and
 * turn an email into a job (linked both ways through Work's Jobs contract).
 */
final readonly class Conversations
{
    public function __construct(
        private InboxAccess $access,
        private People $people,
        private Jobs $jobs,
        private InboxLinks $links,
        private AuditTrail $audit,
        private AuthFactory $auth,
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private ClientDirectory $clients,
        private Leads $leads,
        private Tickets $tickets,
    ) {}

    /**
     * A suggested lead from this conversation (Sprint 21D). Nothing is saved.
     *
     * @return array{title: string, client_name: string, value_minor: int|null, from_ai: bool, company_id: string|null}
     */
    public function leadDraft(Conversation $conversation): array
    {
        $text = (string) ($conversation->messages()->where('direction', 'in')->latest('sent_at')->value('text_body') ?? '');

        return $this->leads->draft($conversation->subject, $text, $conversation->contact_name, $conversation->contact_email)
            + ['company_id' => $conversation->company_id];
    }

    /**
     * Adds the confirmed lead to the sales board and links it to the conversation.
     *
     * @param  array{title: string, client_name: string, value_minor: int}  $lead
     * @return array{id: string, title: string, client_id: string|null}
     */
    public function createLead(Conversation $conversation, ?string $companyId, array $lead): array
    {
        if ($conversation->deal_id !== null) {
            throw new ProblemException(409, 'already-a-lead', 'Already a lead', 'This conversation is already on the sales board.');
        }
        $target = $conversation->company_id ?? $companyId
            ?? throw new ProblemException(422, 'company-required', 'Choose a company', 'Choose which company the lead belongs to.');
        if ($conversation->company_id !== null && $companyId !== null && $companyId !== $conversation->company_id) {
            throw new ProblemException(422, 'wrong-company', 'Wrong company', 'Leads from this inbox belong to its own company.');
        }

        return DB::transaction(function () use ($conversation, $target, $lead): array {
            $deal = $this->leads->create($target, $lead + [
                'contact_email' => $conversation->contact_email, 'contact_phone' => $conversation->contact_phone,
                'owner_id' => $conversation->assignee_id,
            ], 'inbox', $conversation->id);
            $conversation->forceFill(['deal_id' => $deal['id']])->save();
            $this->audit->record('inbox.conversation.lead_created', 'conversation', $conversation->id, $conversation->company_id, ['after' => ['deal' => $deal['title']]]);

            return $deal;
        });
    }

    /**
     * @param  array{view?: string|null, status?: string|null, mailbox_id?: string|null, company_id?: string|null, q?: string|null}  $filters
     * @return CursorPaginator<int, Conversation>
     */
    public function list(array $filters, int $perPage = 30): CursorPaginator
    {
        $query = $this->access->visible(Conversation::query());
        $me = $this->access->userId();

        match ($filters['view'] ?? 'all') {
            'mine' => $query->where('assignee_id', $me),
            'unassigned' => $query->whereNull('assignee_id'),
            default => null,
        };
        $status = $filters['status'] ?? 'open';
        if ($status !== 'any') {
            $query->where('status', $status);
        } else {
            $query->where('status', '!=', 'spam'); // Possible spam only shows when asked for (57G)
        }
        if (($filters['mailbox_id'] ?? null) !== null) {
            $query->where('mailbox_id', $filters['mailbox_id']);
        }
        if (($filters['company_id'] ?? null) !== null) {
            $filters['company_id'] === 'group' ? $query->whereNull('company_id') : $query->where('company_id', $filters['company_id']);
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%'.addcslashes(mb_strtolower($q), '%_\\').'%';
            $digits = (string) preg_replace('/\D/', '', $q);
            $query->where(function (Builder $w) use ($like, $digits): void {
                $w->whereRaw('lower(subject) like ?', [$like])
                    ->orWhereRaw('lower(contact_email) like ?', [$like])
                    ->orWhereRaw('lower(contact_name) like ?', [$like]);
                if (strlen($digits) >= 4) {
                    $w->orWhere('contact_phone', 'like', '%'.$digits.'%');
                }
            });
        }

        return $query->orderByDesc('last_message_at')->orderByDesc('id')->cursorPaginate($perPage);
    }

    /** @return array{conversation: Conversation, messages: Collection<int, Message>, job: JobRef|null} */
    public function open(string $id): array
    {
        $conversation = $this->access->conversation($id);
        $messages = $conversation->messages()->with('attachments')->orderBy('sent_at')->orderBy('created_at')->orderBy('id')->get();
        $job = $conversation->job_id !== null ? $this->jobs->find($conversation->job_id) : null;

        return ['conversation' => $conversation, 'messages' => $messages, 'job' => $job];
    }

    public function assign(Conversation $conversation, ?string $userId): Conversation
    {
        $me = $this->access->userId();
        $taking = $userId === $me && $conversation->assignee_id === null;
        if (! $taking) {
            // Taking an unassigned email needs only "reply"; giving or moving one needs "assign".
            $this->access->assert(Permissions::ASSIGN, $conversation->company_id, 'You can’t give emails to other people.');
        } else {
            $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t work on these emails.');
        }
        if ($userId !== null && $conversation->company_id !== null && ! $this->people->isAssignable($userId, $conversation->company_id)) {
            throw new ProblemException(422, 'not-assignable', 'Can’t give it to them', 'That person isn’t on the team for this company.');
        }
        $previous = $conversation->assignee_id;
        $conversation->forceFill(['assignee_id' => $userId])->save();
        broadcast(new InboxChanged($conversation->company_id, $conversation->id));

        if ($userId !== null && $userId !== $me && $userId !== $previous) {
            $names = $this->people->names([$me]);
            $this->people->notify([$userId], (new ConversationAssignedToYou($conversation->subject, $names[$me] ?? 'Someone', $this->links->conversation($conversation)))->withBrand($this->organisations->mailBrand($conversation->company_id)));
        }

        return $conversation;
    }

    public function setStatus(Conversation $conversation, string $status): Conversation
    {
        $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t work on these emails.');
        if (! in_array($status, Conversation::STATUSES, true)) {
            throw new ProblemException(422, 'bad-status', 'Unknown status', 'Use open, waiting, closed or spam.');
        }
        $was = $conversation->status;
        $conversation->forceFill(['status' => $status])->save();
        if (($was === 'spam') !== ($status === 'spam')) {
            $this->audit->record($status === 'spam' ? 'inbox.conversation.marked_spam' : 'inbox.conversation.not_spam', 'conversation', $conversation->id, $conversation->company_id, []);
        }
        broadcast(new InboxChanged($conversation->company_id, $conversation->id));

        return $conversation;
    }

    /**
     * Someone reports an email as phishing (Sprint 54B): it's marked so
     * colleagues see it, the conversation is closed, and it's audited.
     */
    public function reportPhishing(Conversation $conversation, string $messageId): Message
    {
        $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t work on these emails.');
        $message = Message::query()->where('conversation_id', $conversation->id)->where('direction', 'in')->whereKey($messageId)->first()
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That email isn’t in this conversation.');
        $message->forceFill(['reported_at' => now(), 'reported_by' => $this->access->userId()])->save();
        $conversation->forceFill(['status' => 'closed'])->save();
        $this->audit->record('inbox.message.reported_phishing', 'inbox_message', $message->id, $conversation->company_id,
            ['after' => ['from' => MailSafety::domainOf((string) $message->from_email), 'warnings' => count($message->safety ?? [])]]);
        broadcast(new InboxChanged($conversation->company_id, $conversation->id));

        return $message;
    }

    /** Turns the email into a job in its company (or a chosen company, for the group's inbox). */
    public function createJob(Conversation $conversation, ?string $companyId, ?string $title, ?string $ownerId, bool $asTicket = false): JobRef
    {
        $this->access->assert(Permissions::REPLY, $conversation->company_id, 'You can’t work on these emails.');
        if ($conversation->job_id !== null) {
            $existing = $this->jobs->find($conversation->job_id);
            throw new ProblemException(409, 'already-a-job', 'Already a job', $existing !== null ? "This email is already {$existing->reference}." : 'This email is already a job.');
        }
        $target = $conversation->company_id ?? $companyId
            ?? throw new ProblemException(422, 'company-required', 'Choose a company', 'Choose which company the job belongs to.');
        if ($conversation->company_id !== null && $companyId !== null && $companyId !== $conversation->company_id) {
            throw new ProblemException(422, 'wrong-company', 'Wrong company', 'Jobs from this inbox belong to its own company.');
        }

        $first = $conversation->messages()->where('direction', 'in')->orderBy('sent_at')->first();
        $address = $conversation->contact_email ?? $conversation->contact_phone ?? '';
        $from = $conversation->contact_name !== null ? "{$conversation->contact_name} <{$address}>" : $address;
        $body = trim((string) ($first->text_body ?? ''));
        $description = "From: {$from}\n\n".mb_substr($body, 0, 4000).(mb_strlen($body) > 4000 ? '…' : '');

        return DB::transaction(function () use ($conversation, $target, $title, $ownerId, $description, $asTicket): JobRef {
            // Sprint 25B: a support ticket instead, whose replies go back through this conversation.
            $job = $asTicket ? $this->tickets->fromConversation($target, $title !== null && trim($title) !== '' ? trim($title) : $conversation->subject, $description,
                $conversation->channel === 'whatsapp' ? 'whatsapp' : 'email', $conversation->contact_name, $conversation->contact_email, $conversation->contact_phone,
                $this->clients->findByContact($conversation->contact_email, $conversation->contact_phone)?->id, $ownerId ?? $conversation->assignee_id, 'inbox', $conversation->id, $conversation->subject)
                : $this->jobs->createFromSource(
                    $target,
                    $title !== null && trim($title) !== '' ? trim($title) : $conversation->subject,
                    $description,
                    'inbox',
                    $conversation->id,
                    $conversation->subject,
                    $ownerId ?? $conversation->assignee_id,
                    $this->clients->findByContact($conversation->contact_email, $conversation->contact_phone)?->id,
                );
            $conversation->forceFill(['job_id' => $job->id, 'job_company_id' => $job->companyId])->save();
            $this->audit->record('inbox.conversation.job_created', 'conversation', $conversation->id, $conversation->company_id, ['after' => ['job' => $job->reference]]);

            return $job;
        });
    }

    /** A 5-minute link to an email attachment (the signature is the permission). */
    public function attachmentLink(string $attachmentId): string
    {
        $attachment = $this->access->visible(Attachment::query())->find($attachmentId)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'This file doesn’t exist or you can’t see it.');
        $this->access->conversation((string) Message::query()->whereKey($attachment->message_id)->value('conversation_id'));
        // Sprint 54C: a file with malware was never stored; one still being checked waits.
        if ($attachment->scan_status === 'infected') {
            throw new ProblemException(410, 'file-infected', 'This file had a virus', 'We found malware in this attachment and didn’t keep it. Ask the sender to check their computer.');
        }
        if ($attachment->scan_status === 'pending') {
            throw new ProblemException(409, 'file-being-checked', 'Still being checked', 'We’re checking this file for viruses. Try again in a few minutes.');
        }
        $disk = (string) config('uwh.inbox.attachments_disk');
        if (config("filesystems.disks.{$disk}.driver") === 's3') {
            return Storage::disk($disk)->temporaryUrl($attachment->path, now()->addMinutes(5), [
                'ResponseContentDisposition' => 'attachment; filename="'.addcslashes($attachment->name, '"\\').'"',
                'ResponseContentType' => 'application/octet-stream',
            ]);
        }

        return URL::temporarySignedRoute('api.v1.inbox.attachments.download', now()->addMinutes(5), ['attachment' => $attachment->id]);
    }

    /** Looks up a file for a signed download link. */
    public function forDownload(string $groupId, string $attachmentId): ?Attachment
    {
        return $this->tenancy->run(new TenantContext($groupId, $this->organisations->companyIds()),
            static fn (): ?Attachment => Attachment::query()->find($attachmentId));
    }

    public function userName(): ?string
    {
        $name = $this->auth->guard()->user()?->getAttribute('name');

        return is_string($name) ? $name : null;
    }
}
