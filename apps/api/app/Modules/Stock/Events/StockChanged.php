<?php

declare(strict_types=1);

namespace App\Modules\Stock\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Stock went up or down for these items (published event): reorder checks and anything that shows stock. */
final readonly class StockChanged
{
    use Dispatchable;

    /** @param list<string> $itemIds */
    public function __construct(public string $groupId, public string $companyId, public array $itemIds) {}
}
