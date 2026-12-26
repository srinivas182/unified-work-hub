<?php

declare(strict_types=1);

namespace App\Modules\Clients\Insights;

use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Services\Clients;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Clients: how many, new this month, in touch lately, quiet for three months (Sprint 53A, ADR-0146). */
final readonly class ClientInsight implements ModuleInsight
{
    public function __construct(private Clients $clients, private Organisations $organisations) {}

    public function module(): string
    {
        return 'clients';
    }

    public function switchKey(): string
    {
        return 'clients';
    }

    public function insights(?string $companyId): array
    {
        $base = fn (): Builder => $this->clients->visible(Client::query())
            ->when($companyId !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('home_company_id', $companyId)->orWhereJsonContains('company_ids', $companyId)));
        $row = $base()->toBase()->selectRaw('count(*) as total, count(*) filter (where created_at >= ?) as new_month,
            count(*) filter (where last_contact_at >= ?) as recent, count(*) filter (where last_contact_at < ? or last_contact_at is null) as quiet',
            [Insight::startOfMonth(), now()->subDays(30), now()->subDays(90)])->first();
        $names = $this->organisations->companyNames();
        $byCompany = $base()->whereNotNull('home_company_id')->toBase()->selectRaw('home_company_id, count(*) as n')->groupBy('home_company_id')->orderByDesc('n')->limit(8)->pluck('n', 'home_company_id');

        return [
            'kpis' => [
                Insight::kpi('total', 'Clients', (int) ($row->total ?? 0), link: '/clients'),
                Insight::kpi('new_month', 'New this month', (int) ($row->new_month ?? 0), tone: 'good'),
                Insight::kpi('recent', 'In touch in the last 30 days', (int) ($row->recent ?? 0)),
                Insight::kpi('quiet', 'Quiet for 3 months', (int) ($row->quiet ?? 0), tone: 'warn', hint: 'A good list for a check-in message.'),
            ],
            'series' => ['title' => 'New clients each week', 'unit' => 'clients', 'points' => Insight::weekly($base(), 'created_at')],
            'breakdown' => $companyId === null && count($byCompany) > 1 ? ['title' => 'Clients by company', 'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $names[$k] ?? 'Another company', 'value' => (int) $n], array_keys($byCompany->all()), $byCompany->all()))] : null,
        ];
    }
}
