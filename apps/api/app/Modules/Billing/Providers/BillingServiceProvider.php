<?php

declare(strict_types=1);

namespace App\Modules\Billing\Providers;

use App\Modules\Billing\Services\BillingClientTimeline;
use App\Modules\Clients\Contracts\ClientTimelineSource;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([BillingClientTimeline::class], ClientTimelineSource::TAG);
    }
}
