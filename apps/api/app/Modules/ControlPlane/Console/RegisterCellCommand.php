<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Console;

use App\Modules\ControlPlane\Models\Cell;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** HQ: register a cell and print its signing key once (until the HQ console arrives). */
final class RegisterCellCommand extends Command
{
    protected $signature = 'uwh:cell:register {key : e.g. za-1} {--region=za} {--origin= : https URL the edge forwards to}';

    protected $description = 'Register a cell and print the key it must set as UWH_CONTROL_PLANE_KEY';

    public function handle(): int
    {
        $key = $this->argument('key');
        $region = $this->option('region');
        $origin = $this->option('origin');
        if (! is_string($key) || ! is_string($region) || ! is_string($origin) || ! str_starts_with($origin, 'https://')) {
            $this->error('Give a key, a region and an https origin URL.');

            return self::FAILURE;
        }

        if (preg_match('/^[a-z]{2}-[0-9]+$/', $key) !== 1 || Cell::query()->where('key', $key)->exists()) {
            $this->error('Use a new key like za-1.');

            return self::FAILURE;
        }

        $secret = Str::random(64);
        Cell::create([
            'key' => $key,
            'region' => $region,
            'origin_url' => $origin,
            'signing_key' => $secret,
        ]);

        $this->info("Cell {$key} registered. Set this on the cell as UWH_CONTROL_PLANE_KEY (shown once):");
        $this->line($secret);

        return self::SUCCESS;
    }
}
