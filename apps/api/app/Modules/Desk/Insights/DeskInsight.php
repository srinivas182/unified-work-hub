<?php

declare(strict_types=1);

namespace App\Modules\Desk\Insights;

use App\Modules\Desk\Models\Article;
use App\Modules\Desk\Models\Ticket;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/** Service desk: new tickets, client satisfaction and published help (Sprint 53A, ADR-0146). */
final readonly class DeskInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'desk';
    }

    public function switchKey(): string
    {
        return 'desk';
    }

    public function insights(?string $companyId): array
    {
        $mine = array_values(array_filter($this->access->companiesWhere('work.job.view'), fn (string $c): bool => ! $this->access->isGuestIn($c)));
        $companies = $companyId !== null ? array_values(array_intersect($mine, [$companyId])) : $mine;
        if ($companies === []) {
            throw new AuthorizationException('You can’t see the service desk here.');
        }
        $base = fn (): Builder => Ticket::query()->whereIn('company_id', $companies);
        $ratings = $base()->whereNotNull('rating')->where('rated_at', '>=', now()->subDays(30))->pluck('rating');
        $good = $ratings->filter(fn (mixed $r): bool => $r === 'good')->count();
        $channels = $base()->where('created_at', '>=', Insight::startOfMonth())->toBase()->selectRaw('channel, count(*) as n')->groupBy('channel')->pluck('n', 'channel');
        $words = ['portal' => 'Help page', 'email' => 'Email', 'whatsapp' => 'WhatsApp', 'phone' => 'Phone', 'staff' => 'Added by staff'];

        return [
            'kpis' => [
                Insight::kpi('new_week', 'New tickets this week', $base()->where('created_at', '>=', Insight::startOfWeek())->count(), link: '/desk'),
                Insight::kpi('new_month', 'This month', $base()->where('created_at', '>=', Insight::startOfMonth())->count()),
                Insight::kpi('happy', 'Clients happy (30 days)', $ratings->count() > 0 ? (int) round($good / $ratings->count() * 100) : null, 'percent', $ratings->count() > 0 && $good / $ratings->count() < 0.8 ? 'warn' : 'good',
                    hint: $ratings->count().' ratings'),
                Insight::kpi('articles', 'Help articles published', Article::query()->whereIn('company_id', $companies)->where('status', Article::PUBLISHED)->count()),
            ],
            'series' => ['kpi' => 'new_week', 'title' => 'New tickets each week', 'unit' => 'tickets', 'points' => Insight::weekly($base(), 'created_at')],
            'breakdown' => ['title' => 'This month, by how they came in', 'kind' => 'segments',  'items' => array_values(array_map(fn (string $k, mixed $n): array => ['label' => $words[$k] ?? ucfirst($k), 'value' => (int) $n], array_keys($channels->all()), $channels->all()))],
        ];
    }
}
