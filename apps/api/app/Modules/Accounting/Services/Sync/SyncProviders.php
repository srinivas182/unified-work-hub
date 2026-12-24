<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services\Sync;

use App\Support\Http\ProblemException;

/** The accounting systems a company can sync with (Sprint 36). */
final readonly class SyncProviders
{
    /** @var array<string, AccountingProvider> */
    private array $providers;

    public function __construct(XeroProvider $xero, SageProvider $sage, QuickBooksProvider $quickBooks)
    {
        $this->providers = ['xero' => $xero, 'sage' => $sage, 'quickbooks' => $quickBooks];
    }

    public function get(string $key): AccountingProvider
    {
        return $this->providers[$key] ?? throw new ProblemException(404, 'not-found', 'Not found', 'We don’t sync with that system.');
    }

    /** @return array<string, AccountingProvider> */
    public function all(): array
    {
        return $this->providers;
    }
}
