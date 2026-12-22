<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Services;

use App\Modules\Inbox\Contracts\InboxOverview;
use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Models\Message;
use Illuminate\Database\Eloquent\Builder;

final readonly class InboxOverviewService implements InboxOverview
{
    public function __construct(private InboxAccess $access) {}

    public function counts(?array $companyIds = null): array
    {
        $q = $this->access->visible(Conversation::query())->when($companyIds !== null, fn (Builder $b) => $b->whereIn('company_id', $companyIds ?? []))
            ->where('status', '!=', 'closed');
        $row = $q->toBase()->selectRaw(
            "count(*) as open, count(*) filter (where assignee_id is null) as unassigned, count(*) filter (where assignee_id = ?) as mine,
             count(*) filter (where status = 'open' and last_message_at < ?) as waiting_over_day",
            [$this->access->userIdOrNull(), now()->subDay()],
        )->first();

        return ['open' => (int) ($row->open ?? 0), 'unassigned' => (int) ($row->unassigned ?? 0), 'mine' => (int) ($row->mine ?? 0), 'waiting_over_day' => (int) ($row->waiting_over_day ?? 0)];
    }

    public function search(string $term, int $limit = 8, ?string $companyId = null): array
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';
        $q = $this->access->visible(Conversation::query())
            ->when($companyId !== null, fn (Builder $b) => $b->where('company_id', $companyId))
            ->where(fn (Builder $b) => $b->where('subject', 'ilike', $like)->orWhere('contact_name', 'ilike', $like)
                ->orWhere('contact_email', 'ilike', $like)->orWhere('contact_phone', 'ilike', $like)
                ->orWhereIn('id', Message::query()->select('conversation_id')->where(fn (Builder $m) => $m->where('snippet', 'ilike', $like)->orWhere('subject', 'ilike', $like))))
            ->latest('last_message_at')->limit(max(1, min(25, $limit)));

        return array_values(array_map(fn (Conversation $c): array => [
            'id' => $c->id, 'subject' => $c->subject, 'contact' => $c->contact_name ?? $c->contact_email ?? $c->contact_phone,
            'channel' => $c->channel, 'status' => $c->status, 'last_message_at' => $c->last_message_at?->toIso8601String(),
        ], $q->get()->all()));
    }
}
