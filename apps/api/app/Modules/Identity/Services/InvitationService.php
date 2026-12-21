<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Jobs\SyncPersonToDirectory;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\InvitationToJoin;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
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
    ) {}

    /**
     * @return array{invitation: Invitation, link: string, whatsapp_url: string|null}
     */
    public function invite(User $inviter, string $companyId, ?string $email, ?string $phone, string $role): array
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No tenant context.');

        if (! $context->canSeeCompany($companyId)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose a company you belong to.',
                ['errors' => ['company_id' => ['Choose a company you belong to.']]]);
        }

        $inviterRole = $this->memberships->roleIn($inviter->id, $companyId);
        if ($inviterRole === null || ! in_array($inviterRole, Membership::CAN_INVITE, true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only owners and admins can invite people.');
        }
        if (in_array($role, Membership::GROUP_LEVEL, true) && ! in_array($inviterRole, Membership::GROUP_LEVEL, true)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only group owners and admins can give group-wide roles.');
        }

        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No group.');
        $token = SecretToken::generate();

        $invitation = DB::transaction(function () use ($companyId, $inviter, $email, $phone, $role, $token): Invitation {
            // One open invitation per person and company: a new one replaces the old.
            Invitation::query()->pending()->where('company_id', $companyId)
                ->where(fn ($q) => $email !== null ? $q->where('email', $email) : $q->where('phone', $phone))
                ->update(['revoked_at' => now()]);

            return Invitation::create([
                'company_id' => $companyId,
                'invited_by' => $inviter->id,
                'email' => $email,
                'phone' => $phone,
                'role' => $role,
                'token_hash' => SecretToken::hash($token),
                'expires_at' => now()->addDays((int) config('uwh.identity.invitation_days', 7)),
            ]);
        });

        $link = WebUrl::to($group->primaryHost, 'invitations/accept', ['token' => $token]);
        $companyName = $group->companies[$companyId] ?? $group->name;

        if ($email !== null) {
            Notification::route('mail', $email)->notify(new InvitationToJoin($inviter->name, $companyName, $link));
        }

        $whatsapp = $phone !== null
            ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode("{$inviter->name} invited you to join {$companyName} on Unified Work Hub: {$link}")
            : null;

        return ['invitation' => $invitation, 'link' => $link, 'whatsapp_url' => $whatsapp];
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
        return $this->memberships->withWholeGroup(function () use ($token, $user): Invitation {
            $invitation = $this->lockPending($token);
            $this->assertAddressMatches($invitation, $user);
            $this->join($invitation, $user);

            return $invitation;
        });
    }

    /** Creates an account for a new person and accepts. */
    public function acceptAsNew(string $token, string $name, string $password, ?string $email): User
    {
        return $this->memberships->withWholeGroup(function () use ($token, $name, $password, $email): User {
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
        });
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
        Membership::query()->updateOrCreate(
            ['user_id' => $user->id, 'company_id' => in_array($invitation->role, Membership::GROUP_LEVEL, true) ? null : $invitation->company_id],
            ['role' => $invitation->role, 'status' => 'active', 'expires_at' => null],
        );

        $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();

        SyncPersonToDirectory::dispatch($invitation->group_id, SyncPersonToDirectory::identifiersOf($user->email, $user->phone))->afterCommit();
    }
}
