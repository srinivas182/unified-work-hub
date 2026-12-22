<?php

declare(strict_types=1);

namespace App\Modules\Targets\Contracts;

/**
 * Working time for a company: its working hours, South African public
 * holidays and its own closed days. Other modules (approvals, say) use this
 * to count "2 working hours" the same way time targets do.
 */
interface WorkingTime
{
    /** Working minutes between two moments. */
    public function minutesBetween(?string $companyId, \DateTimeInterface $from, \DateTimeInterface $to): int;

    /** The moment after this many working minutes from $from (UTC). */
    public function addMinutes(?string $companyId, \DateTimeInterface $from, int $minutes): \DateTimeImmutable;
}
