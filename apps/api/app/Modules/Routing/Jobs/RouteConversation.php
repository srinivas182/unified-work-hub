<?php

declare(strict_types=1);

namespace App\Modules\Routing\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Services\Router;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Routes one new request from the group's inbox, with every company of the group in scope. */
final class RouteConversation implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $groupId, public readonly string $conversationId) {}

    public function handle(TenantContextManager $tenancy, Organisations $organisations, Router $router): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn () => $router->route($this->conversationId));
    }
}
