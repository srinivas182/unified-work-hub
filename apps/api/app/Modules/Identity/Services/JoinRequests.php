<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\InviteLink;
use App\Modules\Identity\Models\JoinConfirmation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ConfirmEmailToJoin;
use App\Modules\Identity\Notifications\JoinRequestWaiting;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\Notification;

/**
 * What happens after someone uses an invite link (Sprint 8):
 * - normally, the people who can approve them are told at once;
 * - with an auto-approving link limited to a company domain, the person
 *   confirms they own their address there and is let in straight away.
 *   An address already confirmed earlier counts.
 */
final readonly class JoinRequests
{
    private const MAX_APPROVERS_NOTIFIED = 25;

    private const CONFIRM_HOURS = 48;

    public function __construct(
        private PermissionResolver $permissions,
        private Organisations $organisations,
        private AuditTrail $audit,
    ) {}

    /** Called inside the joining transaction, in the whole group's context. */
    public function afterJoin(InviteLink $link, User $user, Membership $membership): string
    {
        if ($link->auto_approve && $link->allowed_domain !== null) {
            if ($user->email_verified_at !== null && self::inDomain((string) $user->email, $link->allowed_domain)) {
                $this->approve($membership, $user, 'confirmed_email');

                return 'joined';
            }
            $this->sendConfirmation($link, $user, $membership);

            return 'confirm_email';
        }
        $this->tellApprovers($link->company_id, $user);

        return 'waiting_for_approval';
    }

    /** The person clicked the link in their email. */
    public function confirm(string $token): string
    {
        $confirmation = JoinConfirmation::query()->where('token_hash', SecretToken::hash($token))->lockForUpdate()->first();
        if ($confirmation === null || $confirmation->used_at !== null || $confirmation->expires_at->isPast()) {
            throw new ProblemException(404, 'confirmation-not-found', 'Link not found', 'This link has expired or was already used. Open the invite link again to get a new one.');
        }
        $confirmation->forceFill(['used_at' => now()])->save();
        $user = User::query()->find($confirmation->user_id);
        $membership = Membership::query()->find($confirmation->membership_id);
        if ($user === null || $membership === null || $membership->status !== Membership::STATUS_PENDING || $user->email !== $confirmation->email) {
            throw new ProblemException(404, 'confirmation-not-found', 'Link not found', 'This link has expired or was already used. Open the invite link again to get a new one.');
        }
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        // The link may have been turned off since: then an admin decides, as usual.
        $link = InviteLink::query()->find($confirmation->invite_link_id);
        if ($link === null || $link->revoked_at !== null || ! $link->auto_approve) {
            $this->tellApprovers($membership->company_id ?? '', $user);

            return 'waiting_for_approval';
        }
        $this->approve($membership, $user, 'confirmed_email');

        return 'joined';
    }

    /**
     * Active people who can approve joiners in this company.
     *
     * @return list<string>
     */
    public function approvers(string $companyId): array
    {
        $ids = Membership::query()->active()
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $companyId))
            ->orderBy('created_at')->pluck('user_id')->unique()->values()->all();
        $approvers = [];
        foreach ($ids as $id) {
            if ($this->permissions->for((string) $id)->allows(Permissions::PERSON_MANAGE, $companyId)) {
                $approvers[] = (string) $id;
                if (count($approvers) >= self::MAX_APPROVERS_NOTIFIED) {
                    break;
                }
            }
        }

        return $approvers;
    }

    public static function inDomain(string $email, string $domain): bool
    {
        return str_ends_with(mb_strtolower($email), '@'.mb_strtolower($domain));
    }

    private function tellApprovers(string $companyId, User $user): void
    {
        $group = $this->organisations->currentGroup();
        if ($group === null || $companyId === '') {
            return;
        }
        $approvers = User::query()->whereIn('id', $this->approvers($companyId))->get();
        Notification::send($approvers, (new JoinRequestWaiting(
            $user->name,
            $group->companies[$companyId] ?? $group->name,
            WebUrl::to($group->primaryHost, 'settings/people'),
        ))->withBrand($this->organisations->mailBrand($companyId))->afterCommit());
    }

    private function sendConfirmation(InviteLink $link, User $user, Membership $membership): void
    {
        $token = SecretToken::generate();
        JoinConfirmation::create([
            'company_id' => $link->company_id,
            'membership_id' => $membership->id,
            'user_id' => $user->id,
            'invite_link_id' => $link->id,
            'email' => (string) $user->email,
            'token_hash' => SecretToken::hash($token),
            'expires_at' => now()->addHours(self::CONFIRM_HOURS),
        ]);
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No group.');
        $notification = (new ConfirmEmailToJoin($group->companies[$link->company_id] ?? $group->name, WebUrl::to($group->primaryHost, 'join/confirm', ['token' => $token])))
            ->withBrand($this->organisations->mailBrand($link->company_id))->afterCommit();
        Notification::route('mail', (string) $user->email)->notify($notification);
    }

    private function approve(Membership $membership, User $user, string $how): void
    {
        $membership->fill(['status' => Membership::STATUS_ACTIVE])->save();
        $this->audit->record('identity.person.auto_approved', 'person', $user->id, $membership->company_id,
            ['after' => ['role' => $membership->role, 'how' => $how]], $user->id, $user->name);
        $this->permissions->forget($user->id);
    }
}
