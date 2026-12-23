<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 26A (ADR-0063): leave types with South African rules built in,
 * the working week, company days off, balance corrections and the leave
 * itself (requested and approved in 26B).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->jsonb('work_days'); // ISO weekdays, 1 = Monday
            $table->timestamps();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('leave_settings', companyScoped: true);

        Schema::create('leave_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 12); // annual, sick, family, parental, unpaid, custom
            $table->string('name', 60);
            $table->string('color', 9);
            $table->boolean('paid')->default(true);
            $table->decimal('weeks_per_cycle', 5, 2)->nullable(); // annual, sick: weeks of the person's working days
            $table->decimal('days_per_cycle', 6, 2)->nullable();  // family, custom
            $table->unsignedSmallInteger('cycle_months')->default(12);
            $table->string('accrual', 8)->default('upfront'); // upfront, monthly
            $table->boolean('carry_over')->default(false);
            $table->decimal('carry_max', 6, 2)->nullable(); // null: all of it
            $table->unsignedSmallInteger('carry_months')->default(6); // carried days must be taken within this many months
            $table->unsignedSmallInteger('note_after_days')->nullable(); // ask for a note (e.g. sick note) when longer than this
            $table->unsignedSmallInteger('min_service_months')->nullable();
            $table->string('counts', 8)->default('working'); // working, calendar
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'position']);
        });
        Rls::enable('leave_types', companyScoped: true);

        Schema::create('leave_closed_days', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->date('date');
            $table->string('name', 80);
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'date']);
        });
        Rls::enable('leave_closed_days', companyScoped: true);

        Schema::create('leave_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('staff_record_id');
            $table->jsonb('work_days');
            $table->timestamps();
            $table->unique(['group_id', 'staff_record_id']);
        });
        Rls::enable('leave_profiles', companyScoped: true);

        Schema::create('leave_adjustments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('staff_record_id');
            $table->uuid('leave_type_id');
            $table->decimal('days', 6, 2);
            $table->date('effective_on');
            $table->string('reason', 200);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'staff_record_id', 'leave_type_id']);
        });
        Rls::enable('leave_adjustments', companyScoped: true);

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('staff_record_id');
            $table->uuid('user_id')->nullable();
            $table->uuid('leave_type_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('start_half')->default(false);
            $table->boolean('end_half')->default(false);
            $table->decimal('days', 6, 2);
            $table->string('status', 10); // pending, approved, declined, cancelled
            $table->string('reason', 500)->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'starts_on']);
            $table->index(['group_id', 'staff_record_id', 'status']);
        });
        Rls::enable('leave_requests', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['leave_requests', 'leave_adjustments', 'leave_profiles', 'leave_closed_days', 'leave_types', 'leave_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
