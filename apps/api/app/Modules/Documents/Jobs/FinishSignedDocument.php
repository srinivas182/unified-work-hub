<?php

declare(strict_types=1);

namespace App\Modules\Documents\Jobs;

use App\Modules\Documents\Services\Signing;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Everyone has signed: make the signed copy and the certificate, then tell
 * everyone. Tries again if the PDF renderer or storage fails; if every try
 * fails the document stays "finishing" and the sweep (documents:finish-stuck)
 * or the owner's "Finish again" starts it once more.
 */
final class FinishSignedDocument implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public int $uniqueFor = 900;

    public function __construct(public readonly string $groupId, public readonly string $documentId) {}

    public function uniqueId(): string
    {
        return $this->documentId;
    }

    public function handle(TenantContextManager $tenancy, Organisations $organisations, Signing $signing): void
    {
        $companies = $tenancy->run(new TenantContext($this->groupId), fn (): array => $organisations->companyIds());
        $tenancy->run(new TenantContext($this->groupId, $companies), fn () => $signing->finish($this->documentId));
    }
}
