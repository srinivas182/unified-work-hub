<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Data;

use Illuminate\Support\Carbon;

/** What HQ may know about a customer: names, addresses and counts, never business data. */
final readonly class CustomerSummary
{
    public function __construct(
        public string $groupId,
        public ?string $name,
        public string $slug,
        public string $status,
        public string $cell,
        public string $region,
        public ?string $primaryHost,
        public int $paidSeats,
        public int $guests,
        public int $companies,
        public ?Carbon $usageReportedAt,
        public ?Carbon $createdAt,
        /** Sprint 48A: setup, ready or live (ADR-0139). */
        public string $stage = 'live',
        /** Sprint 49A: when the owner went live. */
        public ?Carbon $wentLiveAt = null,
        /** @var list<string> every address the group publishes (its own domain, the platform address…) */
        public array $hosts = [],
    ) {}
}
