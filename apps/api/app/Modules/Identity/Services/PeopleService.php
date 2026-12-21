<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleAssignment;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Changing someone's role, removing them, and approving people who asked to
 * join with an invite link. Group-wide memberships need a group-level actor.
 */
final readonly class PeopleService
{
    public function __construct(
        private PermissionResolver $permissions,
        private RoleAssignment $assignment,
        private AuditTrail $audit,
    ) {}

    /**
     * People in these companies plus everyone with a group-wide role.
     *
     * @param  list<string>  $companyIds
     * @return LengthAwarePaginator<int, Membership>
     */
    public function list(array $companyIds, ?string $status, ?string $search): LengthAwarePaginator
    {
        $query = Membership::query()->with(['user', 'customRole'])
            ->where(fn (Builder $q) => $q->whereIn('company_id', $companyIds)->orWhereNull('company_id'))
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));

        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($search !== null && $search !== '') {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->whereHas('user', fn (Builder $q) => $q->where('name', 'ilike', $term));
        }

        return $query->orderByDesc('status')->orderBy('created_at')->paginate(50);
    }

    public function changeRole(User $actor, Membership $membership, string $roleKey, ?string $roleId): Membership
    {
        $this->assertMayManage($actor, $membership);
        if ($membership->user_id === $actor->id) {
            throw new ProblemException(409, 'own-role', 'You can’t change your own role', 'Ask another admin to change it for you.');
        }

        $effective = $this->permissions->for($actor->id);
        // Changing into or out of a group-wide role moves the membership level, which this screen doesn't do.
        $companyId = $membership->company_id;
        $assigned = $this->assignment->check($effective, $roleKey, $roleId, $companyId);
        if ($assigned->isGroupLevel() !== ($companyId === null)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing',
                $companyId === null ? 'Choose a group-wide role.' : 'Choose a role for this company.',
                ['errors' => ['role' => ['Choose a role at the same level.']]]);
        }
        $this->assertNotLastOwner($membership, $roleKey);

        $before = ['role' => $membership->role, 'role_id' => $membership->role_id];
        DB::transaction(function () use ($membership, $assigned, $before): void {
            $membership->fill(['role' => $assigned->key, 'role_id' => $assigned->roleId])->save();
            $this->audit->record('identity.person.role_changed', 'person', $membership->user_id, $membership->company_id,
                ['before' => $before, 'after' => ['role' => $assigned->key, 'role_id' => $assigned->roleId]]);
        });
        $this->permissions->forget($membership->user_id);

        return $membership;
    }

    public function remove(User $actor, Membership $membership): void
    {
        $this->assertMayManage($actor, $membership);
        if ($membership->user_id === $actor->id) {
            throw new ProblemException(409, 'remove-self', 'You can’t remove yourself', 'Ask another admin to remove you.');
        }
        $this->assertNotLastOwner($membership, null);

        DB::transaction(function () use ($membership): void {
            $this->audit->record('identity.person.removed', 'person', $membership->user_id, $membership->company_id,
                ['before' => ['role' => $membership->role, 'role_id' => $membership->role_id]]);
            $membership->delete();
        });
        $this->permissions->forget($membership->user_id);
    }

    public function approve(User $actor, Membership $membership): Membership
    {
        $this->assertMayManage($actor, $membership);
        if ($membership->status !== Membership::STATUS_PENDING) {
            throw new ProblemException(409, 'not-pending', 'Nothing to approve', 'This person has already been approved.');
        }

        DB::transaction(function () use ($actor, $membership): void {
            $membership->fill(['status' => Membership::STATUS_ACTIVE, 'approved_by' => $actor->id])->save();
            $this->audit->record('identity.person.approved', 'person', $membership->user_id, $membership->company_id,
                ['after' => ['role' => $membership->role, 'role_id' => $membership->role_id]]);
        });
        $this->permissions->forget($membership->user_id);

        return $membership;
    }

    private function assertMayManage(User $actor, Membership $membership): void
    {
        $effective = $this->permissions->for($actor->id);
        $allowed = $membership->company_id === null
            ? $effective->owner || ($effective->groupLevel && in_array(Permissions::PERSON_MANAGE, $effective->everywhere, true))
            : $effective->allows(Permissions::PERSON_MANAGE, $membership->company_id);

        if (! $allowed) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to manage this person.');
        }
        if ($membership->role === RoleCatalogue::OWNER && ! $effective->owner) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only a group owner can change another owner.');
        }
    }

    /** A group always keeps at least one owner. */
    private function assertNotLastOwner(Membership $membership, ?string $newRole): void
    {
        if ($membership->role !== RoleCatalogue::OWNER || $newRole === RoleCatalogue::OWNER) {
            return;
        }
        $owners = Membership::query()->active()->whereNull('company_id')->where('role', RoleCatalogue::OWNER)->count();
        if ($owners <= 1) {
            throw new ProblemException(409, 'last-owner', 'The group needs an owner', 'Make someone else a group owner first.');
        }
    }
}
