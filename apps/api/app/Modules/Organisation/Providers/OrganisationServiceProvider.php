<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Providers;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Events\GroupCreated;
use App\Modules\Organisation\Listeners\QueueDirectorySync;
use App\Modules\Organisation\Services\DomainTenantResolver;
use App\Modules\Organisation\Services\OrganisationService;
use App\Support\Tenancy\TenantResolver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class OrganisationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Organisations::class, OrganisationService::class);
        $this->app->singleton(TenantResolver::class, DomainTenantResolver::class);
    }

    public function boot(): void
    {
        Event::listen(GroupCreated::class, QueueDirectorySync::class);
    }
}
