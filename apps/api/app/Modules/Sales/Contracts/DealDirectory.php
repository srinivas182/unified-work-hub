<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

/** Deals for other modules, for example to start a quote from a deal (published interface, Sprint 22A). */
interface DealDirectory
{
    /** The deal, if it exists and the signed-in person may see it. */
    public function find(string $dealId): ?DealRef;
}
