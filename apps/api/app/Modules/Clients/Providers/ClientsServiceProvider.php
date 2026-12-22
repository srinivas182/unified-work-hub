<?php

declare(strict_types=1);

namespace App\Modules\Clients\Providers;

use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Clients\Services\Directory;
use Illuminate\Support\ServiceProvider;

final class ClientsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ClientDirectory::class, Directory::class);
    }
}
