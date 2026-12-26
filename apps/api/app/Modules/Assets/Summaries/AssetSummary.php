<?php

declare(strict_types=1);

namespace App\Modules\Assets\Summaries;

use App\Modules\Assets\Models\Event;
use App\Modules\Assets\Services\Register;
use App\Support\Http\ProblemException;
use App\Support\Insights\Insight;
use App\Support\Summaries\RecordSummary;

/** An asset: age, cost, faults in 12 months, warranty left (Sprint 53E, ADR-0146). */
final readonly class AssetSummary implements RecordSummary
{
    public function __construct(private Register $register) {}

    public function subject(): string
    {
        return 'asset';
    }

    public function owns(): bool
    {
        return true;
    }

    public function figures(string $id): ?array
    {
        try {
            $a = $this->register->asset($id);
        } catch (ProblemException) {
            return null;
        }
        $faults = Event::query()->where('asset_id', $a->id)->where('kind', 'fault')->where('happened_on', '>=', now()->subYear()->toDateString())->count();
        $warranty = $a->warranty_until !== null ? (int) now(Insight::TZ)->startOfDay()->diffInDays($a->warranty_until, false) : null;

        return [
            Insight::kpi('age', 'Age', $a->bought_on !== null ? round($a->bought_on->diffInDays(now()) / 365, 1) : null, hint: $a->bought_on !== null ? 'years' : 'Purchase date not set'),
            Insight::kpi('cost', 'Cost', $a->cost_minor, 'rands'),
            Insight::kpi('faults', 'Faults in 12 months', $faults, tone: $faults >= 3 ? 'bad' : ($faults > 0 ? 'warn' : 'good')),
            Insight::kpi('warranty', $warranty !== null && $warranty < 0 ? 'Warranty ended' : 'Warranty left', $warranty !== null ? abs($warranty) : null, 'days', $warranty !== null && $warranty < 0 ? 'neutral' : ($warranty !== null && $warranty <= 60 ? 'warn' : 'good')),
        ];
    }
}
