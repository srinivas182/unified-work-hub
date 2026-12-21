<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Someone accepted an invitation and joined a company (published domain event). */
final readonly class InvitationAccepted
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $invitationId,
        public string $userId,
    ) {}
}
