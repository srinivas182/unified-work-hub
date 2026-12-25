<?php

declare(strict_types=1);

namespace App\Modules\Hq\Listeners;

use App\Modules\ControlPlane\Events\GroupMoved;
use App\Modules\Hq\Services\HqAudit;

/** A customer moved to another cell: it goes in the HQ audit log (Sprint 47A-2). */
final readonly class RecordGroupMoved
{
    public function __construct(private HqAudit $audit) {}

    public function handle(GroupMoved $event): void
    {
        $this->audit->record('hq.customer.moved', 'customer', $event->groupId, ['after' => ['from' => $event->fromCell, 'to' => $event->toCell, 'rows' => array_sum($event->tables)]]);
    }
}
