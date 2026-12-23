<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Identity\Jobs\SyncPersonToDirectory;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\InvitationToJoin;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleAssignment;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Roles\SystemRole;
use App\Modules\Organisation\Contracts\Entitlements;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Identifiers\Identifier;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Invite people by email (we send it) or by cell number (the inviter shares
 * the link on WhatsApp in one tap; no messaging provider needed yet).
 */
final readonly class InvitationService
{
    public function __construct(
        private TenantContextManager $tenancy,
        private MembershipContext $memberships,
        private Organisations $organisations,
        private UserDirectory $users,
        private PermissionResolver $permissions,
        private RoleAssignment $assignment,
        private RoleCatalogue $catalogue,
        private AuditTrail $audit,
        private Entitlements $entitlements,
    ) {}

    /**
     * @return array{invitation: Invitation, link: string, whatsapp_url: string|null}
     */
    public function invite(User $inviter, string $companyId, ?string $email, ?string $phone, string $role, ?string $roleId = null, bool $skipInvitePermission = false, bool $baselineStaff = false): array
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No tenant context.');

        if (! $context->canSeeCompany($companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a company you belong to.',
                ['errors' => ['company_id' => ['Choose a company you belong to.']]]);
        }

        $actor = $this->permissions->for($inviter->id);
        if (! $skipInvitePermission && ! $actor->allows('identity.invitation.create', $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to invite people to this company.');
        }
        $guestRoles = array_keys(array_filter($this->catalogue->all(), fn (SystemRole $r): bool => $r->level === SystemRole::LEVEL_GUEST));
        if (! in_array($role, $guestRoles, true)) {
            // Sprint 29A: the package may limit how many people (guests are free); pending invitations count.
            $people = Membership::query()->whereNotIn('role', $guestRoles)->distinct()->count('user_id')
                + Invitation::query()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->whereNotIn('role', $guestRoles)->count();
            $this->entitlements->assertWithin('people', $people + 1);
        }
        if ($role === RoleCatalogue::OWNER) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Make someone a group owner from People once they have joined.',
                ['errors' => ['role' => ['Make someone a group owner from People once they have joined.']]]);
        }
        $assigned = $this->assignment->check($actor, $role, $roleId, $companyId, $baselineStaff);

        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No group.');
        $token = SecretToken::generate();

        $invitation = DB::transaction(function () use ($companyId, $inviter, $email, $phone, $assigned, $token): Invitation {
            // One open invitation per person and company: a new one replaces the old.
            Invitation::query()->pending()->where('company_id', $companyId)
                ->where(fn ($q) => $email !== null ? $q->where('email', $email) : $q->where('phone', $phone))
                ->update(['revoked_at' => now()]);

            $invitation = Invitation::create([
                'company_id' => $companyId,
                'invited_by' => $inviter->id,
                'email' => $email,
                'phone' => $phone,
                'role' => $assigned->key,
                'role_id' => $assigned->roleId,
                'token_hash' => SecretToken::hash($token),
                'expires_at' => now()->addDays((int) config('uwh.identity.invitation_days', 7)),
            ]);
            $this->audit->record('identity.invitation.created', 'invitation', $invitation->id, $companyId,
                ['after' => ['role' => $assigned->key, 'role_id' => $assigned->roleId, 'by' => $email !== null ? 'email' : 'phone']]);

            return $invitation;
        });

        $link = WebUrl::to($group->primaryHost, 'invitations/accept', ['token' => $token]);
        $companyName = $group->companies[$companyId] ?? $group->name;

        if ($email !== null) {
            Notification::route('mail', $email)->notify((new InvitationToJoin($inviter->name, $companyName, $link))->withBrand($this->organisations->mailBrand($companyId)));
        }

        $whatsapp = $phone !== null
            ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode("{$inviter->name} invited you to join {$companyName} on Unified Work Hub: {$link}")
            : null;

        return ['invitation' => $invitation, 'link' => $link, 'whatsapp_url' => $whatsapp];
    }

    /**
     * Invites each row (email address or cell number) on its own, so one bad
     * row doesn't stop the rest. Permission and role are checked once up front.
     *
     * @param  list<string>  $rows
     * @return list<array{row: int, value: string, status: 'invited'|'failed', error: string|null, link: string|null, whatsapp_url: string|null}>
     */
    public function inviteMany(User $inviter, string $companyId, array $rows, string $role, ?string $roleId): array
    {
        $actor = $this->permissions->for($inviter->id);
        if (! $actor->allows('identity.invitation.create', $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to invite people to this company.');
        }
        $this->assignment->check($actor, $role, $roleId, $companyId);

        $results = [];
        $seen = [];
        foreach ($rows as $index => $value) {
            $result = ['row' => $index + 1, 'value' => $value, 'status' => 'failed', 'error' => null, 'link' => null, 'whatsapp_url' => null];
            $email = filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($value) : null;
            $phone = $email === null ? Identifier::normalisePhone($value) : null;
            $key = $email ?? $phone;

            if ($key === null) {
                $result['error'] = 'Not an email address or cell number.';
            } elseif (isset($seen[$key])) {
                $result['error'] = 'Listed twice.';
            } else {
                $seen[$key] = true;
                try {
                    $done = $this->invite($inviter, $companyId, $email, $phone, $role, $roleId);
                    $result = [...$result, 'status' => 'invited', 'link' => $phone !== null ? $done['link'] : null, 'whatsapp_url' => $done['whatsapp_url']];
                } catch (ProblemException $e) {
                    $result['error'] = $e->detail;
                }
            }
            $results[] = $result;
        }

        return $results;
    }

    public function cancel(Invitation $invitation): void
    {
        DB::transaction(function () use ($invitation): void {
            $invitation->forceFill(['revoked_at' => now()])->save();
            $this->audit->record('identity.invitation.cancelled', 'invitation', $invitation->id, $invitation->company_id);
        });
    }

    /** An open invitation for a link's token, in the current workspace. */
    public function findPending(string $token): ?Invitation
    {
        return $this->memberships->withWholeGroup(
            static fn (): ?Invitation => Invitation::query()->pending()->where('token_hash', SecretToken::hash($token))->first(),
        );
    }

    /** Accepts as a person who is already signed in. */
    public function acceptAsExisting(string $token, User $user): Invitation
    {
        return $this->memberships->withWholeGroup(fn (): Invitation => DB::transaction(function () use ($token, $user): Invitation {
            $invitation = $this->lockPending($token);
            $this->assertAddressMatches($invitation, $user);
            $this->join($invitation, $user);

            return $invitation;
        }));
    }

    /** Creates an account for a new person and accepts. */
    public function acceptAsNew(string $token, string $name, string $password, ?string $email): User
    {
        return $this->memberships->withWholeGroup(fn (): User => DB::transaction(function () use ($token, $name, $password, $email): User {
            $invitation = $this->lockPending($token);

            $email = $invitation->email ?? ($email !== null ? mb_strtolower($email) : null);
            if (($email !== null && $this->users->emailTaken($email))
                || ($invitation->phone !== null && $this->users->phoneTaken($invitation->phone))) {
                throw new ProblemException(409, 'account-exists', 'You already have an account',
                    'Sign in first, then open the invitation link again to accept it.');
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'phone' => $invitation->phone,
                'password' => $password,
                // Opening an emailed link proves the address.
                'email_verified_at' => $invitation->email !== null ? now() : null,
            ]);

            $this->join($invitation, $user);

            return $user;
        }));
    }

    private function lockPending(string $token): Invitation
    {
        $invitation = Invitation::query()->pending()->where('token_hash', SecretToken::hash($token))->lockForUpdate()->first();

        return $invitation ?? throw new ProblemException(404, 'invitation-not-found', 'Invitation not found',
            'This invitation link has expired, was cancelled or has already been used. Ask for a new one.');
    }

    private function assertAddressMatches(Invitation $invitation, User $user): void
    {
        $matches = ($invitation->email !== null && mb_strtolower((string) $user->email) === mb_strtolower($invitation->email))
            || ($invitation->phone !== null && $user->phone === $invitation->phone);

        if (! $matches) {
            throw new ProblemException(403, 'invitation-for-someone-else', 'This invitation is for someone else',
                'Sign in with the email address or cell number the invitation was sent to.');
        }
    }

    private function join(Invitation $invitation, User $user): void
    {
        $groupLevel = $invitation->role !== Membership::ROLE_CUSTOM
            ? $this->catalogue->get($invitation->role)?->level === SystemRole::LEVEL_GROUP
            : $invitation->customRole !== null && $this->catalogue->get($invitation->customRole->base)?->level === SystemRole::LEVEL_GROUP;

        Membership::query()->updateOrCreate(
            ['user_id' => $user->id, 'company_id' => $groupLevel ? null : $invitation->company_id],
            ['role' => $invitation->role, 'role_id' => $invitation->role_id, 'status' => Membership::STATUS_ACTIVE, 'expires_at' => null],
        );
        $this->permissions->forget($user->id);

        $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
        $this->audit->record('identity.invitation.accepted', 'invitation', $invitation->id, $invitation->company_id,
            actorId: $user->id, actorName: $user->name);

        SyncPersonToDirectory::dispatch($invitation->group_id, SyncPersonToDirectory::identifiersOf($user->email, $user->phone))->afterCommit();
        // Inside the transaction: listeners (e.g. sharing a job with a new guest) commit or fail with the join.
        InvitationAccepted::dispatch($invitation->group_id, $invitation->company_id, $invitation->id, $user->id);
    }
}
