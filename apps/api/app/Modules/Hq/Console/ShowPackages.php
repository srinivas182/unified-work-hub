<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Http\Presenters\HqPresenter;
use App\Modules\Hq\Models\Package;
use App\Modules\Hq\Models\Subscription;
use Illuminate\Console\Command;

/**
 * Prints the packages exactly as HQ's Packages page receives them, to diagnose that page without
 * signing in (run as the "hq-packages" server job). Packages hold names, prices and module lists:
 * no personal data or secrets.
 */
final class ShowPackages extends Command
{
    protected $signature = 'uwh:hq:packages';

    protected $description = 'Print the packages as the HQ Packages page receives them (JSON)';

    public function handle(HqPresenter $presenter): int
    {
        $counts = Subscription::query()->selectRaw('package_id, count(*) as n')->groupBy('package_id')->pluck('n', 'package_id');
        $data = Package::query()->orderBy('key')->orderByDesc('version')->get()
            ->map(fn (Package $p): array => $presenter->package($p, (int) ($counts[$p->id] ?? 0)))->values()->all();
        $this->line((string) json_encode(['data' => $data], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
