<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Console;

use App\Support\Http\ControlPlaneClient;
use App\Support\Platform\PlatformConfig;
use Illuminate\Console\Command;

/**
 * Fetches the platform keys HQ set (runs by itself every ten minutes, as a
 * backstop for the push when HQ saves). Keeps the last keys if the control
 * plane can't be reached.
 */
final class SyncPlatformKeys extends Command
{
    protected $signature = 'integrations:platform-keys';

    protected $description = 'Fetch the platform keys set in the HQ console';

    public function handle(ControlPlaneClient $controlPlane, PlatformConfig $platform): int
    {
        try {
            $response = $controlPlane->get('platform/settings');
        } catch (\Throwable $e) {
            $this->warn('Control plane not reachable: '.$e->getMessage());

            return self::SUCCESS;
        }
        if (! $response->successful() || ! is_array($response->json('data'))) {
            $this->warn('Control plane answered '.$response->status().'.');

            return self::SUCCESS;
        }
        $platform->store((array) $response->json('data'));
        $this->info('Platform keys up to date.');

        return self::SUCCESS;
    }
}
