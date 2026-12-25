<?php

declare(strict_types=1);

namespace App\Modules\Hq\Listeners;

use App\Modules\ControlPlane\Contracts\GroupMoves;
use App\Modules\ControlPlane\Events\CellReady;
use App\Modules\Hq\Services\HqAudit;

/** A new cell is live: it goes in the HQ audit log, and its customer moves in if HQ asked (Sprint 47A). */
final readonly class RecordCellReady
{
    public function __construct(private HqAudit $audit, private GroupMoves $moves) {}

    public function handle(CellReady $event): void
    {
        $this->audit->record('hq.cell.ready', 'cell', $event->cellId, ['after' => ['key' => $event->cellKey, 'group' => $event->dedicatedGroupId]]);
        // Sprint 47A-2: when HQ asked, the customer moves in as soon as their cell is live.
        if ($event->moveGroupWhenReady && $event->dedicatedGroupId !== null) {
            $this->moves->start($event->dedicatedGroupId, $event->cellId, 'Unified Work Hub (when the cell was ready)');
        }
    }
}
