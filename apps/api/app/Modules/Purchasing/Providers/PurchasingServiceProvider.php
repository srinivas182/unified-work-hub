<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Purchasing\Services\PurchaseRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PurchasingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [PurchaseRequests::class, 'decided']);
    }
}
