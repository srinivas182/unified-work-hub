<?php

declare(strict_types=1);

namespace App\Modules\Documents\Insights;

use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Documents: out for signature, signed this month, average days to sign, by where they stand (Sprint 53C, ADR-0146). */
final readonly class DocumentInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'documents';
    }

    public function switchKey(): string
    {
        return 'documents';
    }

    public function insights(?string $companyId): array
    {
        $companies = Insight::companies($this->allowed([Permissions::VIEW, Permissions::MANAGE]), $companyId, 'You can’t see documents here.');
        $base = fn (): Builder => Document::query()->whereIn('company_id', $companies);
        $out = $base()->where('status', 'out_for_signature');
        $stale = (clone $out)->where('sent_at', '<', now()->subDays(7))->count();
        $avg = $base()->where('status', 'signed')->whereNotNull('sent_at')->whereNotNull('completed_at')->where('completed_at', '>=', now()->subDays(90))
            ->toBase()->selectRaw('avg(extract(epoch from (completed_at - sent_at)) / 86400) as d')->value('d');

        return [
            'kpis' => [
                Insight::kpi('out', 'Out for signature', (clone $out)->count(), link: '/documents'),
                Insight::kpi('stale', 'Waiting over a week', $stale, tone: Insight::zeroIsGood($stale), hint: 'Send a reminder'),
                Insight::kpi('signed_month', 'Signed this month', $base()->where('status', 'signed')->where('completed_at', '>=', Insight::startOfMonth())->count(), tone: 'good'),
                Insight::kpi('days', 'Average time to sign', $avg !== null ? round((float) $avg, 1) : null, 'days'),
            ],
            'series' => ['title' => 'Documents signed each week', 'unit' => 'documents', 'points' => Insight::weekly($base()->where('status', 'signed'), 'completed_at')],
            'breakdown' => ['title' => 'Everything, by where it stands', 'kind' => 'segments',  'items' => Insight::byStatus($base(), ['draft' => 'Drafts', 'out_for_signature' => 'Out for signature', 'signed' => 'Signed', 'declined' => 'Declined', 'voided' => 'Cancelled'])],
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
