<?php

declare(strict_types=1);

namespace App\Modules\Staff\Providers;

use App\Modules\Identity\Events\InvitationAccepted;
use App\Modules\Staff\Contracts\StaffDirectory;
use App\Modules\Staff\Insights\StaffInsight;
use App\Modules\Staff\Listeners\LinkNewStaffMember;
use App\Modules\Staff\Privacy\StaffPersonalData;
use App\Modules\Staff\Services\StaffLookup;
use App\Support\Insights\ModuleInsight;
use App\Support\Privacy\PersonalDataSources;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class StaffServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([StaffInsight::class], ModuleInsight::TAG);
        $this->app->tag([StaffPersonalData::class], PersonalDataSources::TAG);
        $this->app->bind(StaffDirectory::class, StaffLookup::class);
    }

    public function boot(): void
    {
        Event::listen(InvitationAccepted::class, LinkNewStaffMember::class);
    }
}
