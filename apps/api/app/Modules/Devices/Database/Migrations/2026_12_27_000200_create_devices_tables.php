<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 28C (ADR-0073): IT services pack v2: client devices linked to
 * tickets, support contracts with hours and time targets, maintenance visits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('client_id');
            $table->string('name', 120);
            $table->string('kind', 12); // laptop, desktop, printer, router, switch, server, phone, cctv, other
            $table->string('make_model', 120)->nullable();
            $table->string('serial', 80)->nullable();
            $table->string('site', 120)->nullable();
            $table->string('used_by', 120)->nullable();
            $table->date('purchased_on')->nullable();
            $table->date('warranty_ends_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->jsonb('reminded')->default('[]');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'client_id']);
        });
        Rls::enable('devices_devices', companyScoped: true);

        Schema::create('devices_job_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('device_id');
            $table->uuid('job_id');
            $table->timestamps();
            $table->unique(['group_id', 'device_id', 'job_id']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('devices_job_links', companyScoped: true);

        Schema::create('devices_contracts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('client_id');
            $table->string('plan', 60);
            $table->unsignedInteger('monthly_minutes')->default(0);
            $table->unsignedInteger('respond_minutes')->nullable();
            $table->unsignedInteger('resolve_minutes')->nullable();
            $table->boolean('after_hours')->default(false);
            $table->unsignedBigInteger('monthly_fee_minor')->default(0);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('visit_every_months')->nullable();
            $table->date('next_visit_on')->nullable();
            $table->uuid('visit_owner_id')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'client_id']);
        });
        Rls::enable('devices_contracts', companyScoped: true);

        // Which workspaces have a warranty reminder or a maintenance visit due (ids and dates only).
        Schema::create('devices_due', function (Blueprint $table): void {
            $table->uuid('item_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices_due');
        Schema::dropIfExists('devices_contracts');
        Schema::dropIfExists('devices_job_links');
        Schema::dropIfExists('devices_devices');
    }
};
