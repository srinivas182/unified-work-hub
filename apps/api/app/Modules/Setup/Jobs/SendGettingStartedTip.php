<?php

declare(strict_types=1);

namespace App\Modules\Setup\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Setup\Services\GettingStarted;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one workspace's getting-started tip for today, inside its own context (Sprint 29B). */
final class SendGettingStartedTip implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, GettingStarted $gettingStarted, Organisations $organisations): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn () => $gettingStarted->sendDue($this->groupId));
    }
}
