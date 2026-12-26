<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Presenters;

use App\Modules\Desk\Contracts\Tickets;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Models\Attachment;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Mailbox;
use App\Modules\Inbox\Models\Message;
use App\Modules\Inbox\Permissions;
use App\Modules\Inbox\Services\InboxAccess;
use App\Modules\Work\Contracts\JobRef;
use Illuminate\Support\Collection;

/** API shapes for the inbox. Provider tokens never appear here. */
final readonly class InboxPresenter
{
    public function __construct(private People $people, private InboxAccess $access, private Tickets $tickets) {}

    /** @return array<string, mixed> */
    public function mailbox(Mailbox $mailbox): array
    {
        return [
            'id' => $mailbox->id,
            'company_id' => $mailbox->company_id,
            'name' => $mailbox->name,
            'kind' => $mailbox->kind,
            'address' => $mailbox->address,
            'public_address' => $mailbox->public_address,
            'status' => $mailbox->status,
            'last_synced_at' => $mailbox->last_synced_at?->toIso8601String(),
            'problem' => $mailbox->last_error,
            'sends_from' => $mailbox->isConnected() || $mailbox->isWhatsApp() ? $mailbox->address : (string) config('mail.from.address'),
            'job_updates' => $mailbox->settings['job_updates'] ?? null,
        ];
    }

    /**
     * @param  iterable<Conversation>  $conversations
     * @return list<array<string, mixed>>
     */
    public function list(iterable $conversations): array
    {
        $items = [];
        $people = [];
        foreach ($conversations as $c) {
            $items[] = $c;
            if ($c->assignee_id !== null) {
                $people[$c->assignee_id] = true;
            }
        }
        $names = $this->people->names(array_keys($people));
        // The latest message's first words for each conversation, in one query (Sprint 20B).
        $ids = array_map(fn (Conversation $c): string => $c->id, $items);
        $snippets = $ids === [] ? collect() : Message::query()->select(['conversation_id', 'snippet', 'direction'])->distinct('conversation_id')
            ->whereIn('conversation_id', $ids)->orderBy('conversation_id')->orderByDesc('sent_at')->get()->keyBy('conversation_id');

        return array_map(function (Conversation $c) use ($names, $snippets): array {
            $last = $snippets->get($c->id);

            return $this->summary($c, $names) + [
                'snippet' => $last?->snippet,
                'last_from_us' => $last !== null && $last->direction === 'out',
            ];
        }, $items);
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    public function summary(Conversation $c, array $names = []): array
    {
        return [
            'id' => $c->id,
            'company_id' => $c->company_id,
            'mailbox_id' => $c->mailbox_id,
            'subject' => $c->subject,
            'status' => $c->status,
            'channel' => $c->channel,
            'contact' => ['email' => $c->contact_email, 'phone' => $c->contact_phone, 'name' => $c->contact_name],
            'assignee' => $c->assignee_id === null ? null : ['id' => $c->assignee_id, 'name' => $names[$c->assignee_id] ?? null],
            'job_id' => $c->job_id,
            'message_count' => $c->message_count,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Message>  $messages
     * @return array<string, mixed>
     */
    public function detail(Conversation $c, Collection $messages, ?JobRef $job): array
    {
        $ids = array_values(array_unique(array_filter([$c->assignee_id, ...$messages->pluck('sent_by')->all()])));
        $names = $this->people->names(array_map('strval', $ids));
        $mailbox = $c->mailbox;

        return [
            ...$this->summary($c, $names),
            'mailbox' => $mailbox !== null ? $this->mailbox($mailbox) : null,
            'job' => $job?->toArray(),
            'deal_id' => $c->deal_id,
            // WhatsApp: free-form replies until then; after that, only templates.
            'reply_window_closes_at' => $c->window_closes_at?->toIso8601String(),
            'can' => [
                'reply' => $this->access->can(Permissions::REPLY, $c->company_id),
                'assign' => $this->access->can(Permissions::ASSIGN, $c->company_id),
                // Sprint 25B: "Make a ticket" when the company's service desk is on.
                'ticket' => $c->company_id !== null && $this->tickets->enabled($c->company_id),
            ],
            'messages' => $messages->map(fn (Message $m): array => [
                'id' => $m->id,
                'direction' => $m->direction,
                'kind' => $m->kind,
                'from' => ['email' => $m->from_email, 'phone' => $m->from_phone, 'name' => $m->from_name],
                'to' => $m->to,
                'cc' => $m->cc,
                'subject' => $m->subject,
                'text' => $m->text_body,
                'html' => $m->html_body,
                'sent_by' => $m->sent_by === null ? null : ['id' => $m->sent_by, 'name' => $names[$m->sent_by] ?? null],
                'delivery' => $m->delivery,
                'sent_at' => $m->sent_at->toIso8601String(),
                // Sprint 54B: phishing warnings, and whether someone reported it.
                'safety' => $m->safety ?? [],
                'reported' => $m->reported_at !== null,
                'attachments' => $m->attachments->map(fn (Attachment $a): array => [
                    'id' => $a->id, 'name' => $a->name, 'mime' => $a->mime, 'size' => $a->size,
                    'scan' => $a->scan_status, 'threat' => $a->threat,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
