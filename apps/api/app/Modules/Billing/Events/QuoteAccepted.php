<?php

declare(strict_types=1);

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** A client accepted a quote (published event, Sprint 22B). Sales wins the quote's deal. */
final readonly class QuoteAccepted
{
    use Dispatchable;

    public function __construct(
        public string $groupId,
        public string $companyId,
        public string $quoteId,
        public string $number,
        public ?string $dealId,
        public ?string $clientId,
        public int $totalMinor,
    ) {}
}
