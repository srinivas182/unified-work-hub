<?php

declare(strict_types=1);

namespace App\Modules\Hq\Listeners;

use App\Modules\ControlPlane\Events\CellReady;
use App\Modules\Hq\Services\HqAudit;

/** A new cell is live: it goes in the HQ audit log (Sprint 47A). */
final readonly class RecordCellReady
{
    public function __construct(private HqAudit $audit) {}

    public function handle(CellReady $event): void
    {
        $this->audit->record('hq.cell.ready', 'cell', $event->cellId, ['after' => ['key' => $event->cellKey, 'group' => $event->dedicatedGroupId]]);
    }
}
