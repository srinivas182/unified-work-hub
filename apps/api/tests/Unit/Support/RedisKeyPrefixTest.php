<?php

declare(strict_types=1);

use App\Support\Redis\KeyPrefix;

// A cell and HQ sharing one Redis must never share a queue (each worker failed the other's jobs).
it('gives the control plane its own Redis prefix and keeps the cell on the original one', function (): void {
    expect(KeyPrefix::for('Unified Work Hub', 'cell'))->toBe('unified-work-hub-database-')
        ->and(KeyPrefix::for('Unified Work Hub', 'control-plane'))->toBe('unified-work-hub-hq-database-')
        ->and(KeyPrefix::for('', 'cell'))->toBe('laravel-database-')
        ->and(KeyPrefix::for('Unified Work Hub', 'cell'))->not->toBe(KeyPrefix::for('Unified Work Hub', 'control-plane'));
});
