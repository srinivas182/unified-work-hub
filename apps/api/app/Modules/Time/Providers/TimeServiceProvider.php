<?php

declare(strict_types=1);

namespace App\Modules\Time\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Time\Services\Timesheets;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class TimeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [Timesheets::class, 'decided']);
    }
}
