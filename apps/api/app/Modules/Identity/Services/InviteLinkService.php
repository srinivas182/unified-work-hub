<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Jobs\SyncPersonToDirectory;
use App\Modules\Identity\Models\InviteLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\RoleAssignment;
use App\Modules\Identity\Roles\SystemRole;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Invite links: share one link (e.g. in a team WhatsApp group). Anyone who
 * opens it can ask to join that company with the link's role; an admin
 * approves each person before they get in. Links expire (1–90 days), can be
 * limited to a number of uses or an email domain, and can be turned off.
 * Only company roles: group-wide and guest access is never given by link.
 */
final readonly class InviteLinkService
{
    public function __construct(
        private PermissionResolver $permissions,
        private RoleAssignment $assignment,
        private MembershipContext $memberships,
        private Organisations $organisations,
        private UserDirectory $users,
        private AuditTrail $audit,
        private JoinRequests $joinRequests,
    ) {}

    /** @return array{link: InviteLink, url: string} */
    public function create(User $actor, string $companyId, string $role, ?string $roleId, int $days, ?int $maxUses, ?string $allowedDomain, bool $autoApprove = false): array
    {
        if ($autoApprove && $allowedDomain === null) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'To let people in without approval, limit the link to your company’s email domain.',
                ['errors' => ['auto_approve' => ['Limit the link to your company’s email domain first.']]]);
        }
        if ($autoApprove && in_array($allowedDomain, (array) config('uwh.identity.public_email_domains', []), true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', "Anyone can get an @{$allowedDomain} address, so people joining with it need approval.",
                ['errors' => ['auto_approve' => ['Use your company’s own email domain to let people in without approval.']]]);
        }
        $effective = $this->permissions->for($actor->id);
        if (! $effective->allows(Permissions::INVITATION_CREATE, $companyId)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to invite people to this company.');
        }
        $assigned = $this->assignment->check($effective, $role, $roleId, $companyId);
        if ($assigned->level !== SystemRole::LEVEL_COMPANY) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Invite links can only give company roles. Invite guests and group roles one by one.',
                ['errors' => ['role' => ['Choose a company role.']]]);
        }

        $token = SecretToken::generate();
        $link = DB::transaction(function () use ($actor, $companyId, $assigned, $token, $days, $maxUses, $allowedDomain, $autoApprove): InviteLink {
            $link = InviteLink::create([
                'company_id' => $companyId,
                'role' => $assigned->key,
                'role_id' => $assigned->roleId,
                'token_hash' => SecretToken::hash($token),
                'created_by' => $actor->id,
                'allowed_domain' => $allowedDomain,
                'auto_approve' => $autoApprove,
                'max_uses' => $maxUses,
                'expires_at' => now()->addDays($days),
            ]);
            $this->audit->record('identity.invite_link.created', 'invite_link', $link->id, $companyId,
                ['after' => ['role' => $assigned->key, 'role_id' => $assigned->roleId, 'days' => $days, 'max_uses' => $maxUses, 'allowed_domain' => $allowedDomain, 'auto_approve' => $autoApprove]]);

            return $link;
        });

        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No group.');

        return ['link' => $link, 'url' => WebUrl::to($group->primaryHost, 'join', ['token' => $token])];
    }

    public function revoke(User $actor, InviteLink $link): void
    {
        if (! $this->permissions->for($actor->id)->allows(Permissions::INVITATION_CREATE, $link->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You don’t have permission to change this link.');
        }

        DB::transaction(function () use ($link): void {
            $link->forceFill(['revoked_at' => now()])->save();
            $this->audit->record('identity.invite_link.revoked', 'invite_link', $link->id, $link->company_id);
        });
    }

    public function findOpen(string $token): ?InviteLink
    {
        return $this->memberships->withWholeGroup(
            static fn (): ?InviteLink => InviteLink::query()->open()->with('customRole')->where('token_hash', SecretToken::hash($token))->first(),
        );
    }

    /**
     * A new person asks to join: creates their account and a membership
     * waiting for approval (or for them to confirm their email).
     *
     * @return array{user: User, status: string}
     */
    public function joinAsNew(string $token, string $name, string $email, string $password): array
    {
        return $this->memberships->withWholeGroup(fn (): array => DB::transaction(function () use ($token, $name, $email, $password): array {
            $link = $this->lockOpen($token);
            $email = mb_strtolower($email);
            $this->assertDomain($link, $email);

            if ($this->users->emailTaken($email)) {
                throw new ProblemException(409, 'account-exists', 'You already have an account',
                    'Sign in first, then open the link again to ask to join.');
            }

            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);

            return ['user' => $user, 'status' => $this->addPending($link, $user)];
        }));
    }

    /** Someone already in the group asks to join another company with the link. Returns what happens next. */
    public function joinAsExisting(string $token, User $user): string
    {
        return $this->memberships->withWholeGroup(fn (): string => DB::transaction(function () use ($token, $user): string {
            $link = $this->lockOpen($token);
            $this->assertDomain($link, (string) $user->email);

            $exists = Membership::query()->where('user_id', $user->id)
                ->where(fn ($q) => $q->where('company_id', $link->company_id)->orWhereNull('company_id'))->exists();
            if ($exists) {
                throw new ProblemException(409, 'already-member', 'You’re already in this company', 'You can already open this company.');
            }

            return $this->addPending($link, $user);
        }));
    }

    /** The person confirmed their email from a domain-limited link. */
    public function confirmEmail(string $token): string
    {
        return $this->memberships->withWholeGroup(fn (): string => DB::transaction(fn (): string => $this->joinRequests->confirm($token)));
    }

    private function addPending(InviteLink $link, User $user): string
    {
        $membership = Membership::create([
            'user_id' => $user->id,
            'company_id' => $link->company_id,
            'role' => $link->role,
            'role_id' => $link->role_id,
            'status' => Membership::STATUS_PENDING,
        ]);
        $link->increment('uses');
        $this->audit->record('identity.invite_link.joined', 'person', $user->id, $link->company_id,
            ['after' => ['invite_link_id' => $link->id, 'status' => Membership::STATUS_PENDING]], $user->id, $user->name);

        SyncPersonToDirectory::dispatch($link->group_id, SyncPersonToDirectory::identifiersOf($user->email, $user->phone))->afterCommit();

        return $this->joinRequests->afterJoin($link, $user, $membership);
    }

    private function lockOpen(string $token): InviteLink
    {
        return InviteLink::query()->open()->where('token_hash', SecretToken::hash($token))->lockForUpdate()->first()
            ?? throw self::notFound();
    }

    private function assertDomain(InviteLink $link, string $email): void
    {
        if ($link->allowed_domain !== null && ! str_ends_with(mb_strtolower($email), '@'.$link->allowed_domain)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', "Use your @{$link->allowed_domain} email address.",
                ['errors' => ['email' => ["Use your @{$link->allowed_domain} email address."]]]);
        }
    }

    public static function notFound(): ProblemException
    {
        return new ProblemException(404, 'invite-link-not-found', 'Link not found',
            'This link has expired, was turned off or has been used up. Ask for a new one.');
    }
}
