<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Roles\PermissionResolver;
use App\Modules\Identity\Roles\SystemRole;
use App\Support\Http\ControlPlaneClient;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the control plane how many paid seats and free guests a group has
 * (ADR-0021). A person counts once, however many companies they're in; a
 * person who is only ever a guest is free. Waiting-for-approval people don't
 * count. Counts only: no names leave the cell.
 */
final class ReportUsage implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 10;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300, 900];

    /** One report per group per minute is plenty. */
    public int $uniqueFor = 60;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, PermissionResolver $resolver, ControlPlaneClient $controlPlane): void
    {
        $counts = $tenancy->run(new TenantContext($this->groupId), function () use ($resolver): array {
            $paid = [];
            $guests = [];
            foreach (Membership::query()->active()->with('customRole')->get() as $membership) {
                $level = $resolver->roleGrants($membership->role, $membership->customRole)['level'];
                if ($level === SystemRole::LEVEL_GUEST) {
                    $guests[$membership->user_id] = true;
                } else {
                    $paid[$membership->user_id] = true;
                }
            }

            return ['paid_seats' => count($paid), 'guests' => count(array_diff_key($guests, $paid))];
        });

        $controlPlane->put("directory/groups/{$this->groupId}/usage", $counts);
    }
}
