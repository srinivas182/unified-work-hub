<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/* Sprint 47A-3 (ADR-0135): the scale test keeps working, saves its report and leaves nothing behind. */
it('runs a small scale test, saves the report and rolls everything back', function (): void {
    Storage::fake('local');
    $this->artisan('uwh:scale-test', ['--groups' => 300, '--cells' => 3, '--cell-groups' => 30, '--audit' => 2, '--samples' => 5])->assertSuccessful();

    $files = Storage::disk('local')->files('scale');
    expect($files)->toHaveCount(1);
    $report = json_decode((string) Storage::disk('local')->get($files[0]), true);
    expect($report['design'])->toBe(['groups' => 300, 'cells' => 3, 'groups_per_cell' => 30])
        ->and(array_keys($report['results_ms']))->toContain('Edge address lookup (host → cell)', 'Latest 50 audit events (row-level security on)')
        ->and($report['results_ms']['Workspace finder (email → workspaces)']['n'])->toBe(5);

    $owner = DB::connection('pgsql_owner');
    expect($owner->table('cp_cells')->where('key', 'like', 'scale-%')->count())->toBe(0)
        ->and($owner->table('cp_groups')->where('slug', 'like', 'scale-%')->count())->toBe(0);
});
