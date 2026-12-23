<?php

declare(strict_types=1);

namespace App\Modules\Leave\Providers;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Inbox\Events\MessageReceived;
use App\Modules\Leave\Services\LeaveRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class LeaveServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(ApprovalDecided::class, [LeaveRequests::class, 'decided']);
        Event::listen(MessageReceived::class, [LeaveRequests::class, 'fromWhatsApp']);
    }
}
