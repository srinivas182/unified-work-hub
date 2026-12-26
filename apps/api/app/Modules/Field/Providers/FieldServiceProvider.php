<?php

declare(strict_types=1);

namespace App\Modules\Field\Providers;

use App\Modules\Field\Insights\FieldInsight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Support\ServiceProvider;

/** Field service (Sprint 42, ADR-0118 to ADR-0120). */
final class FieldServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([FieldInsight::class], ModuleInsight::TAG);
    }

    public function boot(): void {}
}
