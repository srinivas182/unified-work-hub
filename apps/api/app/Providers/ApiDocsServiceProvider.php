<?php

declare(strict_types=1);

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Support\ServiceProvider;

/**
 * OpenAPI document generation (Scramble). The exported document is committed as
 * packages/api-client/openapi.json; web and mobile clients are generated from it.
 */
final class ApiDocsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // A relative server URL keeps the exported document identical in every
        // environment, so CI can check it is up to date. Clients set the host.
        Scramble::afterOpenApiGenerated(function (OpenApi $openApi): void {
            $openApi->servers = [new Server('/api/v1')];
        });
    }
}
