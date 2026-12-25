<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Jobs;

use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Models\Domain;
use App\Modules\Organisation\Models\Group;
use App\Support\Http\ControlPlaneClient;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells the control plane that this cell hosts a group, and at which web
 * addresses, so the edge can route to it (ADR-0016).
 */
final class SyncGroupToDirectory implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 10;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300, 900];

    public function __construct(public readonly string $groupId) {}

    public function handle(TenantContextManager $tenancy, ControlPlaneClient $controlPlane): void
    {
        $payload = $tenancy->run(new TenantContext($this->groupId), function (): ?array {
            $group = Group::query()->first();
            if ($group === null) {
                return null;
            }

            return [
                'slug' => $group->slug,
                'name' => $group->name,
                'status' => $group->status,
                'companies' => Company::query()->active()->count(),
                // Sprint 46A: the partner who referred it, if any.
                'referral_code' => $group->referral_code,
                // Only active addresses: pending custom domains get no route yet (ADR-0018).
                'hosts' => Domain::query()->where('group_id', $group->id)->where('status', Domain::STATUS_ACTIVE)->orderBy('host')->get()
                    ->map(fn (Domain $d): array => ['host' => $d->host, 'is_primary' => $d->is_primary])->values()->all(),
            ];
        });

        if ($payload !== null) {
            $controlPlane->put("directory/groups/{$this->groupId}", $payload);
        }
    }
}
