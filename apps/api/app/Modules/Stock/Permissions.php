<?php

declare(strict_types=1);

namespace App\Modules\Stock;

/** Stock permissions (declared in module.json, ADR-0020, ADR-0112). */
final class Permissions
{
    /** See items, where they are and how many. */
    public const VIEW = 'stock.item.view';

    /** Use parts on a job (from a van or store). */
    public const USE = 'stock.part.use';

    /** Receive stock, move it between places and count it. */
    public const MOVE = 'stock.movement.record';

    /** Add items and places, set reorder levels, and correct stock. */
    public const MANAGE = 'stock.item.manage';
}
