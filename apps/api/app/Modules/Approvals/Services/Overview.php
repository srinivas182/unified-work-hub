<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Contracts\ApprovalsOverview;
use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Identity\Contracts\People;
use Illuminate\Support\Carbon;

final readonly class Overview implements ApprovalsOverview
{
    public function __construct(private ApprovalQuery $query, private ApprovalAccess $access, private People $people) {}

    public function waitingForMe(int $limit = 5): array
    {
        $items = $this->query->list(['show' => 'waiting'])->take($limit);
        $names = $this->people->names(array_values(array_unique(array_map(fn (ApprovalRequest $r): string => $r->requested_by, $items->all()))));

        return [
            'count' => $this->query->waitingCount(),
            'items' => array_values(array_map(fn (ApprovalRequest $r): array => [
                'id' => $r->id, 'title' => $r->title, 'amount_text' => Money::format($r->amount, $r->currency),
                'requested_by' => $names[$r->requested_by] ?? null, 'since' => $r->created_at->toIso8601String(),
            ], $items->all())),
        ];
    }

    public function pending(array $companyIds): array
    {
        $base = $this->access->visible(ApprovalRequest::query())->where('status', 'pending')->whereIn('company_id', $companyIds);
        $by = [];
        foreach ((clone $base)->toBase()->selectRaw('company_id, count(*) as n')->groupBy('company_id')->get() as $row) {
            $by[(string) $row->company_id] = (int) $row->n;
        }
        $oldest = (clone $base)->oldest()->value('created_at');

        return ['pending' => array_sum($by), 'oldest_since' => $oldest !== null ? Carbon::parse((string) $oldest)->toIso8601String() : null, 'by_company' => $by];
    }
}
