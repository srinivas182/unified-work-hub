<?php

declare(strict_types=1);

namespace App\Modules\Staff\Providers;

use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Listeners\LinkNewStaffMember;
use App\Modules\Staff\Services\StaffLookup;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class StaffServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StaffDirectory::class, StaffLookup::class);
    }

    public function boot(): void
    {
        Event::listen(InvitationAccepted::class, LinkNewStaffMember::class);
    }
}
