<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 29A (ADR-0074): the workspace's package as HQ last sent it: modules,
 * limits and what is on sale, plus the module trials the owner started here.
 * No row means no package set (own hosting, early customers): everything is allowed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_entitlements', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->string('package_key', 60);
            $table->string('package_name', 80);
            $table->jsonb('modules')->default('[]');
            $table->jsonb('limits')->default('{}');
            $table->string('status', 16)->default('active');
            $table->date('trial_ends_on')->nullable();
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->jsonb('offers')->default('[]');
            $table->jsonb('module_trials')->default('{}'); // module key => last day
            $table->timestamps();
        });
        Rls::enable('organisation_entitlements');
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_entitlements');
    }
};
