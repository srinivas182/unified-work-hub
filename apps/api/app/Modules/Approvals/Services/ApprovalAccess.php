<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Approvals\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees which approvals: what you asked for and what you're asked to
 * decide, always; everything in companies where you hold approvals.request.view.
 */
final readonly class ApprovalAccess
{
    public function __construct(private Access $access, private AuthFactory $auth) {}

    public function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }

    public function can(string $permission, ?string $companyId): bool
    {
        if ($companyId === null) {
            return $this->access->allowsGroupWide($permission);
        }

        return ! $this->access->isGuestIn($companyId) && in_array($companyId, $this->access->companiesWhere($permission), true);
    }

    /** @return list<string> */
    public function companies(string $permission): array
    {
        return array_values(array_filter($this->access->companiesWhere($permission), fn (string $c): bool => ! $this->access->isGuestIn($c)));
    }

    /**
     * @param  Builder<ApprovalRequest>  $query
     * @return Builder<ApprovalRequest>
     */
    public function visible(Builder $query): Builder
    {
        $me = $this->me();
        $companies = $this->companies(Permissions::VIEW);

        return $query->where(fn (Builder $q) => $q->where('requested_by', $me)
            ->orWhereIn('company_id', $companies)
            ->orWhereHas('decisions', fn (Builder $d) => $d->where('approver_id', $me)));
    }

    public function request(string $id): ApprovalRequest
    {
        $request = $this->visible(ApprovalRequest::query())->find($id);

        return $request ?? throw new ProblemException(404, 'not-found', 'Not found', 'That approval doesn’t exist or you can’t see it.');
    }

    public function assertManage(?string $companyId): void
    {
        if (! $this->can(Permissions::MANAGE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', $companyId === null
                ? 'Only group admins can set approval rules for every company.'
                : 'You can’t set up approvals for this company.');
        }
    }
}
