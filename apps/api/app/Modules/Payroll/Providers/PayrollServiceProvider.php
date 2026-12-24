<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Providers;

use App\Modules\Payroll\Privacy\PayrollPersonalData;
use App\Support\Privacy\PersonalDataSources;
use Illuminate\Support\ServiceProvider;

/** Payroll (Sprint 37, ADR-0102 to ADR-0104). */
final class PayrollServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([PayrollPersonalData::class], PersonalDataSources::TAG);
    }
}
