<?php

declare(strict_types=1);

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Contracts\Invitations;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Roles\RoleCatalogue;
use App\Modules\Identity\Roles\SystemRole;
use App\Support\Http\ProblemException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

final readonly class GuestInviter implements Invitations
{
    public function __construct(
        private InvitationService $invitations,
        private RoleCatalogue $catalogue,
        private AuthFactory $auth,
    ) {}

    public function inviteGuest(string $companyId, string $email, string $role): array
    {
        $user = $this->auth->guard()->user();
        if (! $user instanceof User) {
            throw new \LogicException('Not signed in.');
        }
        if ($this->catalogue->get($role)?->level !== SystemRole::LEVEL_GUEST) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose client, supplier or contributor.',
                ['errors' => ['role' => ['Choose client, supplier or contributor.']]]);
        }

        // Sharing a job is the reason to invite, so "share" stands in for "invite"
        // permission here; the role itself is still checked as for any invitation.
        $result = $this->invitations->invite($user, $companyId, mb_strtolower($email), null, $role, null, skipInvitePermission: true);

        return ['invitation_id' => $result['invitation']->id, 'link' => $result['link']];
    }

    public function inviteStaff(string $companyId, ?string $email, ?string $phone): array
    {
        $user = $this->auth->guard()->user();
        if (! $user instanceof User) {
            throw new \LogicException('Not signed in.');
        }
        // The Staff module has checked the person keeps staff records there (ADR-0061): that stands in for "invite", for the staff role only.
        $result = $this->invitations->invite($user, $companyId, $email !== null ? mb_strtolower($email) : null, $phone, 'staff', skipInvitePermission: true, baselineStaff: true);

        return ['invitation_id' => $result['invitation']->id, 'link' => $result['link'], 'whatsapp_url' => $result['whatsapp_url']];
    }
}
