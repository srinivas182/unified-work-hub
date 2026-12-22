<?php

declare(strict_types=1);

namespace App\Modules\Routing\Jobs;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Routing\Models\Check;
use App\Modules\Routing\Models\RoutedRequest;
use App\Modules\Routing\Services\Router;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Escalates requests in one workspace that waited in triage past their time limit. */
final class ChaseTriage implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, Organisations $organisations, Router $router): void
    {
        $due = Check::query()->where('group_id', $this->groupId)->where('check_at', '<=', now())->pluck('request_id')->all();
        if ($due === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), function () use ($due, $router): void {
            $found = RoutedRequest::query()->whereIn('id', $due)->get();
            foreach ($found as $request) {
                $router->chase($request);
            }
            Check::query()->whereIn('request_id', array_diff($due, $found->pluck('id')->all()))->delete();
        });
    }
}
