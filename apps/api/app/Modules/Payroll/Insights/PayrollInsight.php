<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Insights;

use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Permissions;
use App\Modules\Payroll\Services\PayrollAccess;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/**
 * Payroll: people paid, the last run's net pay, what goes to SARS, and runs still open.
 * Only payroll managers see it; amounts are totals, never one person's pay (Sprint 53B, ADR-0146).
 */
final readonly class PayrollInsight implements ModuleInsight
{
    public function __construct(private PayrollAccess $access) {}

    public function module(): string
    {
        return 'payroll';
    }

    public function switchKey(): string
    {
        return 'payroll';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->access->companies(Permissions::MANAGE), $companyId, 'You can’t see payroll here.');
        $runs = fn (): Builder => PayRun::query()->whereIn('company_id', $companies);
        $lastDate = $runs()->where('status', 'finalised')->max('pay_date');
        $last = $lastDate !== null ? $runs()->where('status', 'finalised')->where('pay_date', $lastDate)->toBase()
            ->selectRaw('coalesce(sum(net_minor),0) as net, coalesce(sum(paye_minor),0) as paye, coalesce(sum(uif_minor),0) as uif, coalesce(sum(sdl_minor),0) as sdl, coalesce(sum(deductions_minor),0) as ded, coalesce(sum(employer_minor),0) as emp')->first() : null;
        $drafts = $runs()->where('status', 'draft')->count();
        $sars = $last !== null ? (int) $last->paye + (int) $last->uif + (int) $last->sdl : null;
        $r = fn (mixed $v): int => (int) round((int) $v / 100);

        return [
            'kpis' => [
                Insight::kpi('people', 'People on payroll', Employee::query()->whereIn('company_id', $companies)->where('status', 'active')->count(), link: '/payroll'),
                Insight::kpi('net', 'Net pay, last run', $last !== null ? (int) $last->net : null, 'rands', hint: $lastDate !== null ? 'Paid '.substr((string) $lastDate, 0, 10) : 'No run finished yet'),
                Insight::kpi('sars', 'To SARS, last run', $sars, 'rands', hint: 'PAYE, UIF and SDL'),
                Insight::kpi('drafts', 'Runs not finished', $drafts, tone: $drafts > 0 ? 'warn' : 'good'),
            ],
            'series' => ['title' => 'Net pay each week paid', 'unit' => 'rands', 'points' => Insight::weeklyRands($runs()->where('status', 'finalised'), 'pay_date', 'net_minor', dateOnly: true)],
            'breakdown' => $last !== null ? ['title' => 'Last run, where the money goes', 'kind' => 'segments',  'format' => 'rands', 'items' => array_values(array_filter([
                ['label' => 'Net pay to staff', 'value' => $r($last->net)], ['label' => 'PAYE', 'value' => $r($last->paye)], ['label' => 'UIF', 'value' => $r($last->uif)],
                ['label' => 'SDL', 'value' => $r($last->sdl)], ['label' => 'Other deductions', 'value' => $r($last->ded)],
            ], fn (array $i): bool => $i['value'] > 0))] : null,
        ];
    }
}
