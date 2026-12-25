<?php

declare(strict_types=1);

namespace App\Modules\Stock\Providers;

use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Stock\Contracts\JobMaterials;
use App\Modules\Stock\Events\StockChanged;
use App\Modules\Stock\Services\Deliveries;
use App\Modules\Stock\Services\JobParts;
use App\Modules\Stock\Services\Reorders;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class StockServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(JobMaterials::class, JobParts::class);
    }

    public function boot(): void
    {
        Event::listen(StockChanged::class, [Reorders::class, 'changed']);
        Event::listen(GoodsReceived::class, [Deliveries::class, 'received']);
    }
}
