<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Lists of approvals: waiting for me, asked by me, or all I can see. */
final readonly class ApprovalQuery
{
    public function __construct(private ApprovalAccess $access) {}

    /**
     * @param  array{show?: string|null, status?: string|null, company_id?: string|null, job_id?: string|null}  $filters
     * @return Collection<int, ApprovalRequest>
     */
    public function list(array $filters): Collection
    {
        $query = $this->access->visible(ApprovalRequest::query())->with('decisions');
        match ($filters['show'] ?? 'waiting') {
            'waiting' => $this->waitingForMe($query),
            'mine' => $query->where('requested_by', $this->access->me()),
            default => null,
        };

        return $query->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['company_id'] ?? null, fn (Builder $q, string $c) => $q->where('company_id', $c))
            ->when($filters['job_id'] ?? null, fn (Builder $q, string $j) => $q->where('job_id', $j))
            ->latest()->limit(200)->get();
    }

    /** Sprint 53A: waiting for me in one company, or everywhere. */
    public function waitingCountIn(?string $companyId): int
    {
        return $this->waitingForMe($this->access->visible(ApprovalRequest::query())->when($companyId !== null, fn (Builder $q) => $q->where('company_id', $companyId)))->count();
    }

    public function waitingCount(): int
    {
        return $this->waitingForMe($this->access->visible(ApprovalRequest::query()))->count();
    }

    /**
     * @param  Builder<ApprovalRequest>  $query
     * @return Builder<ApprovalRequest>
     */
    private function waitingForMe(Builder $query): Builder
    {
        $me = $this->access->me();

        return $query->where('status', 'pending')->whereHas('decisions', fn (Builder $d) => $d->where('approver_id', $me)
            ->where('status', 'waiting')->whereColumn('approval_decisions.step', 'approval_requests.current_step'));
    }
}
