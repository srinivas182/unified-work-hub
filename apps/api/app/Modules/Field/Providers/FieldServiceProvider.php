<?php

declare(strict_types=1);

namespace App\Modules\Field\Providers;

use Illuminate\Support\ServiceProvider;

/** Field service (Sprint 42, ADR-0118 to ADR-0120). */
final class FieldServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void {}
}
