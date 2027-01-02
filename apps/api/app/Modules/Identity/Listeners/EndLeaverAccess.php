<?php

declare(strict_types=1);

namespace App\Modules\Identity\Listeners;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Services\MembershipContext;
use App\Modules\Identity\Services\MobileTokenService;
use App\Modules\Staff\Events\StaffLeaving;
use App\Modules\Staff\Events\StaffLeft;
use App\Support\Dates\SaDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Leavers (Staff "last day"): someone's sign-in access to that company ends
 * when their last day is over, South African time. Only their membership of
 * that company changes; a group-wide role (like group owner) is left alone.
 * The membership is kept, expired, so the history stays.
 */
final readonly class EndLeaverAccess
{
    public function __construct(
        private MembershipContext $memberships,
        private PermissionResolver $permissions,
        private MobileTokenService $tokens,
        private AuditTrail $audit,
    ) {}

    /** The last day was set or changed: their access ends at midnight after it. */
    public function leaving(StaffLeaving $e): void
    {
        $membership = $this->membership($e->companyId, $e->userId);
        if ($membership === null) {
            return;
        }
        $ends = Carbon::instance(CarbonImmutable::parse($e->lastDay, SaDate::TIMEZONE)->addDay()->startOfDay()->utc());
        $before = $membership->expires_at?->toIso8601String();
        $membership->forceFill(['expires_at' => $ends])->save();
        $this->permissions->forget($membership->user_id);
        $this->audit->record('identity.person.access_ending', 'person', $membership->user_id, $membership->company_id,
            ['before' => ['access_ends' => $before], 'after' => ['access_ends' => $ends->toIso8601String(), 'last_day' => $e->lastDay]]);
    }

    /** The last day is over: make sure access has ended, and sign them out of their devices for this workspace if nothing else is left. */
    public function left(StaffLeft $e): void
    {
        $membership = $this->membership($e->companyId, $e->userId);
        if ($membership === null || $e->userId === null) {
            return;
        }
        if ($membership->expires_at === null || $membership->expires_at->isFuture()) {
            $membership->forceFill(['expires_at' => Carbon::now()])->save();
        }
        $this->permissions->forget($e->userId);
        $userId = $e->userId;
        $stillMember = $this->memberships->withWholeGroup(fn (): bool => Membership::query()->active()->where('user_id', $userId)->exists());
        if (! $stillMember) {
            $this->tokens->revokeForGroup($userId, $e->groupId);
        }
        $this->audit->record('identity.person.access_ended', 'person', $userId, $e->companyId, ['after' => ['last_day' => $e->lastDay, 'signed_out' => ! $stillMember]]);
    }

    private function membership(string $companyId, ?string $userId): ?Membership
    {
        if ($userId === null) {
            return null; // They never joined, so there's no sign-in to end.
        }

        return $this->memberships->withWholeGroup(fn (): ?Membership => Membership::query()->where('company_id', $companyId)->where('user_id', $userId)->first());
    }
}
