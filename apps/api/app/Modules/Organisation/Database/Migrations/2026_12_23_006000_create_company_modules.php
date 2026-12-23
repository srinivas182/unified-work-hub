<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 26C (ADR-0065): optional modules switched on or off per company,
 * and each module's company settings. No row means on, with default settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_company_modules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('module_key', 40);
            $table->boolean('enabled')->default(true);
            $table->jsonb('settings')->default('{}');
            $table->uuid('changed_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'module_key']);
        });
        Rls::enable('organisation_company_modules', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_company_modules');
    }
};
