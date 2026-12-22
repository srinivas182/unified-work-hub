<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Time targets (Sprint 11, ADR-0026): working hours per company (or for the
 * whole group), time target rules with their escalation chain, and one clock
 * per job and kind. `target_checks` holds only ids and times so the scheduler
 * can find due work across workspaces; it has no personal data and no RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('target_hours', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = the group's default
            $table->string('timezone', 40)->default('Africa/Johannesburg');
            $table->jsonb('week'); // {"1": [["08:00","17:00"]], …, "7": []} (ISO weekday)
            $table->boolean('public_holidays')->default(true); // South African public holidays are closed days
            $table->jsonb('closed_days')->default('[]'); // extra closed dates, e.g. the December shutdown
            $table->timestamps();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('target_hours', companyScoped: true, groupWideRows: true);

        Schema::create('target_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = every company in the group
            $table->string('name', 80);
            $table->string('job_type', 40)->nullable(); // null = any type
            $table->string('priority', 10)->nullable(); // null = any priority
            $table->unsignedInteger('respond_minutes')->nullable(); // working minutes to pick it up
            $table->unsignedInteger('resolve_minutes'); // working minutes to finish it
            $table->jsonb('pause_statuses')->default('[]'); // e.g. ["waiting_client"]: the clock stops
            $table->unsignedTinyInteger('remind_at')->default(50); // % of time used
            $table->unsignedTinyInteger('warn_at')->default(75);
            $table->jsonb('escalation'); // [{after_minutes, to: [{kind: owner|role|user, role?, id?}]}]
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('target_rules', companyScoped: true, groupWideRows: true);

        Schema::create('target_clocks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->foreignUuid('rule_id')->nullable()->constrained('target_rules')->nullOnDelete();
            $table->string('kind', 10); // respond, resolve
            $table->unsignedInteger('target_minutes');
            $table->unsignedInteger('used_minutes')->default(0); // working minutes before the current run
            $table->timestamp('running_since')->nullable(); // null while paused or stopped
            $table->timestamp('due_at')->nullable(); // projected, in working time
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('warned_at')->nullable();
            $table->timestamp('missed_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('stopped_at')->nullable();
            $table->string('outcome', 8)->nullable(); // met, missed
            $table->jsonb('escalation'); // snapshot of the rule's chain when the clock started
            $table->unsignedTinyInteger('remind_at');
            $table->unsignedTinyInteger('warn_at');
            $table->timestamps();
            $table->unique(['job_id', 'kind']);
            $table->index(['group_id', 'company_id', 'stopped_at']);
        });
        Rls::enable('target_clocks', companyScoped: true);

        Schema::create('target_checks', function (Blueprint $table): void {
            $table->uuid('clock_id')->primary();
            $table->uuid('group_id');
            $table->timestamp('check_at');
            $table->index('check_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('target_checks');
        Schema::dropIfExists('target_clocks');
        Schema::dropIfExists('target_rules');
        Schema::dropIfExists('target_hours');
    }
};
