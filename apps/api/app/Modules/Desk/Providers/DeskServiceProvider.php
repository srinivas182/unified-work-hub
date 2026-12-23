<?php

declare(strict_types=1);

namespace App\Modules\Desk\Providers;

use App\Modules\Desk\Services\ServiceDesk;
use App\Modules\Work\Events\JobStatusChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class DeskServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(JobStatusChanged::class, [ServiceDesk::class, 'workJobChanged']);
    }
}
