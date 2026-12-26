<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Insights;

use App\Modules\Inbox\Models\Conversation;
use App\Modules\Inbox\Services\InboxAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Inbox: open, nobody on it, waiting over a day, new this week (Sprint 53A, ADR-0146). */
final readonly class InboxInsight implements ModuleInsight
{
    public function __construct(private InboxAccess $access) {}

    public function module(): string
    {
        return 'inbox';
    }

    public function switchKey(): string
    {
        return 'inbox';
    }

    public function insights(?string $companyId): array
    {
        $base = fn (): Builder => $this->access->visible(Conversation::query())->when($companyId !== null, fn (Builder $q) => $q->where('company_id', $companyId));
        $row = $base()->toBase()->selectRaw(
            "count(*) filter (where status != 'closed') as open, count(*) filter (where status != 'closed' and assignee_id is null) as unassigned,
             count(*) filter (where status = 'open' and last_message_at < ?) as waiting, count(*) filter (where created_at >= ?) as new_week",
            [now()->subDay(), Insight::startOfWeek()],
        )->first();
        $channels = $base()->where('status', '!=', 'closed')->toBase()->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel');
        $words = ['whatsapp' => 'WhatsApp', 'email' => 'Email', 'chat' => 'Website chat', 'sms' => 'SMS'];

        return [
            'kpis' => [
                Insight::kpi('open', 'Open conversations', (int) ($row->open ?? 0), link: '/inbox'),
                Insight::kpi('unassigned', 'Nobody on it', (int) ($row->unassigned ?? 0), tone: Insight::zeroIsGood((int) ($row->unassigned ?? 0))),
                Insight::kpi('waiting', 'Waiting over a day', (int) ($row->waiting ?? 0), tone: Insight::zeroIsGood((int) ($row->waiting ?? 0))),
                Insight::kpi('new_week', 'New this week', (int) ($row->new_week ?? 0)),
            ],
            'series' => ['kpi' => 'new_week', 'title' => 'New conversations each week', 'unit' => 'conversations', 'points' => Insight::weekly($base(), 'created_at')],
            'breakdown' => ['title' => 'Open by channel', 'kind' => 'segments',  'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $words[$k] ?? ucfirst($k), 'value' => (int) $n], array_keys($channels->all()), $channels->all()))],
        ];
    }
}
