<?php

declare(strict_types=1);

namespace App\Modules\Compliance\Insights;

use App\Modules\Compliance\Models\Certificate;
use App\Modules\Compliance\Models\Run;
use App\Modules\Compliance\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Compliance: checks due and missed, done on time, certificates expiring (Sprint 53C, ADR-0146). */
final readonly class ComplianceInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'compliance';
    }

    public function switchKey(): string
    {
        return 'compliance';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::VIEW, Permissions::CHECK, Permissions::MANAGE]), $companyId, 'You can’t see compliance here.');
        $runs = fn (): Builder => Run::query()->whereIn('company_id', $companies);
        $today = now(Insight::TZ)->toDateString();
        $closed = $runs()->whereIn('status', ['done', 'missed'])->where('due_on', '>=', now(Insight::TZ)->subDays(90)->toDateString());
        $done = (clone $closed)->where('status', 'done')->count();
        $total = (clone $closed)->count();
        $certs = Certificate::query()->whereIn('company_id', $companies)->whereNotNull('expires_on');
        $expiring = (clone $certs)->whereBetween('expires_on', [$today, now(Insight::TZ)->addDays(60)->toDateString()])->count();
        $expired = (clone $certs)->where('expires_on', '<', $today)->count();

        $timeline = Insight::timeline('Certificates expiring', (clone $certs)->where('expires_on', '<=', now(Insight::TZ)->addDays(120)->toDateString())->get(['name', 'expires_on'])
            ->map(fn (Certificate $c): array => [$c->expires_on ?? now(), $c->name]));

        return [
            'kpis' => [
                Insight::kpi('due', 'Checks due this week', $runs()->where('status', 'open')->where('due_on', '<', now(Insight::TZ)->startOfWeek()->addWeek()->toDateString())->count(), link: '/compliance'),
                Insight::kpi('missed', 'Checks missed', $runs()->where('status', 'missed')->where('due_on', '>=', now(Insight::TZ)->subDays(30)->toDateString())->count(), tone: 'bad', hint: 'Last 30 days'),
                Insight::target(Insight::kpi('on_time', 'Checks done (90 days)', $total > 0 ? (int) round($done / $total * 100) : null, 'percent', $total > 0 && $done / $total < 0.95 ? 'warn' : 'good'), 95),
                Insight::kpi('certs', 'Certificates expiring in 60 days', $expiring, tone: $expired > 0 ? 'bad' : ($expiring > 0 ? 'warn' : 'good'), hint: $expired > 0 ? "{$expired} already expired" : null),
            ],
            'series' => ['title' => 'Checks done each week', 'unit' => 'checks', 'points' => Insight::weekly($runs()->where('status', 'done'), 'done_at')],
            'breakdown' => ['title' => 'Last 90 days', 'kind' => 'segments',  'items' => Insight::byStatus(clone $closed, ['done' => 'Done', 'missed' => 'Missed'])],
            'timeline' => $timeline,
        ];
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function allowed(array $permissions): array
    {
        $out = [];
        foreach ($permissions as $p) {
            foreach ($this->access->companiesWhere($p) as $c) {
                if (! $this->access->isGuestIn($c)) {
                    $out[] = $c;
                }
            }
        }

        return array_values(array_unique($out));
    }
}
