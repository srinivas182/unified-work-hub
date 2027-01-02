<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A pay run was finalised (Sprint 37C): the books post it. Amounts in cents. */
final class PayRunFinalised
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $runId,
        public string $label,
        public string $payDate,
        public int $grossMinor,
        public int $payeMinor,
        public int $uifEmployeeMinor,
        public int $uifEmployerMinor,
        public int $sdlMinor,
        public int $deductionsMinor,
        public int $employerMinor,
        public int $netMinor,
        // Batch C (ADR-0171): the books entry's source id; the run's id unless the run was undone and finalised again.
        public ?string $postingRef = null,
    ) {}
}
