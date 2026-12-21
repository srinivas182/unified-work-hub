<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Models\Membership;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Records a wrong password for a known account, after the response has gone,
 * so the sign-in form's timing never reveals that the account exists. Only
 * for people who belong to this workspace (the job sets the tenant context itself).
 */
final class RecordFailedSignIn
{
    use Dispatchable;

    public function __construct(public string $groupId, public string $userId, public string $userName) {}

    public function handle(AuditTrail $audit, TenantContextManager $tenancy): void
    {
        $tenancy->run(new TenantContext($this->groupId), function () use ($audit): void {
            if (! Membership::query()->where('user_id', $this->userId)->exists()) {
                return;
            }
            $audit->record('identity.sign_in.failed', 'person', $this->userId, actorId: $this->userId, actorName: $this->userName);
        });
    }
}
