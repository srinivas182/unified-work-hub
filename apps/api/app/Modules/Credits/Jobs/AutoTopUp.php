<?php

declare(strict_types=1);

namespace App\Modules\Credits\Jobs;

use App\Modules\Credits\Services\Credits;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Tops a wallet up with the saved card or debit order when it runs low (Sprint 29D). */
final class AutoTopUp implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(public readonly string $groupId, public readonly string $walletId) {}

    public function uniqueId(): string
    {
        return $this->walletId;
    }

    public function handle(TenantContextManager $tenancy, Organisations $organisations, Credits $credits): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn () => $credits->autoTopUp($this->walletId));
    }
}
