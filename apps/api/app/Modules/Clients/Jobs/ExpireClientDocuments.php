<?php

declare(strict_types=1);

namespace App\Modules\Clients\Jobs;

use App\Modules\Clients\Models\ClientDocumentExpiry;
use App\Modules\Clients\Services\ClientDocuments;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;

/** Asks again for one workspace's client documents that ran out (Sprint 27A). */
final class ExpireClientDocuments implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId) {}

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(TenantContextManager $tenancy, ClientDocuments $documents, Organisations $organisations): void
    {
        $ids = ClientDocumentExpiry::query()->where('group_id', $this->groupId)->where('expires_on', '<=', Carbon::today()->toDateString())
            ->pluck('document_id')->map(fn ($id): string => (string) $id)->all();
        if ($ids === []) {
            return;
        }
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn (): int => $documents->expire(array_values($ids)));
    }
}
