<?php

declare(strict_types=1);

namespace App\Modules\Staff\Providers;

use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Staff\Listeners\LinkNewStaffMember;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class StaffServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(InvitationAccepted::class, LinkNewStaffMember::class);
    }
}
