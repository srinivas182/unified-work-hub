<?php

declare(strict_types=1);

namespace App\Modules\ControlPlane\Providers;

use App\Modules\ControlPlane\Console\RegisterCellCommand;
use App\Modules\ControlPlane\Contracts\CellFleet;
use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\ControlPlane\Contracts\CustomHostnameProvider;
use App\Modules\ControlPlane\Contracts\EdgeRoutePublisher;
use App\Modules\ControlPlane\Contracts\GroupMoves;
use App\Modules\ControlPlane\Contracts\Safeguards;
use App\Modules\ControlPlane\Services\CellBroadcast;
use App\Modules\ControlPlane\Services\CellProvisioning;
use App\Modules\ControlPlane\Services\CellSafeguards;
use App\Modules\ControlPlane\Services\CellSigningKeys;
use App\Modules\ControlPlane\Services\CloudflareCustomHostnames;
use App\Modules\ControlPlane\Services\CloudflareKvPublisher;
use App\Modules\ControlPlane\Services\CustomerDirectory;
use App\Modules\ControlPlane\Services\GroupMover;
use App\Modules\ControlPlane\Services\LocalCustomHostnames;
use App\Modules\ControlPlane\Services\LogEdgeRoutePublisher;
use App\Support\Security\SigningKeys;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ControlPlaneServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // On the control plane, internal requests are signed by cells.
        $this->app->singleton(SigningKeys::class, CellSigningKeys::class);
        $this->app->bind(Customers::class, CustomerDirectory::class);
        $this->app->bind(Cells::class, CellBroadcast::class);
        $this->app->bind(CellFleet::class, CellProvisioning::class);
        $this->app->bind(Safeguards::class, CellSafeguards::class);
        $this->app->bind(GroupMoves::class, GroupMover::class);

        $this->app->singleton(EdgeRoutePublisher::class, function (): EdgeRoutePublisher {
            $cf = config('uwh.edge.cloudflare');

            return is_array($cf) && ($cf['api_token'] ?? '') !== ''
                ? new CloudflareKvPublisher((string) $cf['account_id'], (string) $cf['kv_namespace_id'], (string) $cf['api_token'])
                : new LogEdgeRoutePublisher;
        });

        $this->registerCustomHostnames();
    }

    private function registerCustomHostnames(): void
    {
        $this->app->singleton(CustomHostnameProvider::class, function (): CustomHostnameProvider {
            $cf = config('uwh.edge.cloudflare');
            if (is_array($cf) && ($cf['api_token'] ?? '') !== '' && ($cf['zone_id'] ?? '') !== '') {
                return new CloudflareCustomHostnames((string) $cf['zone_id'], (string) $cf['api_token']);
            }
            if ($this->app->isProduction()) {
                throw new \RuntimeException('CLOUDFLARE_ZONE_ID and CLOUDFLARE_API_TOKEN are required in production.');
            }

            return new LocalCustomHostnames;
        });
    }

    public function boot(): void
    {
        RateLimiter::for('workspace-finder', fn (Request $r): Limit => Limit::perMinutes(15, 5)->by('finder:'.$r->ip()));

        if ($this->app->runningInConsole()) {
            $this->commands([RegisterCellCommand::class]);
        }
    }
}
