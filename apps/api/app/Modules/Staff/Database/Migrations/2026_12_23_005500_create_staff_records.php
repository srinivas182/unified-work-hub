<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 25D (ADR-0061): staff records. Only what's needed to run the work:
 * who, role, manager, where and when they start, and a work email or cell.
 * Onboarding and leaving checklists are jobs built from the company's checklists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('user_id')->nullable();
            $table->uuid('invitation_id')->nullable();
            $table->string('full_name', 120);
            $table->string('job_title', 120);
            $table->string('department', 80)->nullable();
            $table->uuid('manager_id')->nullable();
            $table->string('employment_type', 20)->default('permanent'); // permanent, fixed_term, part_time, contractor
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('work_email', 190)->nullable();
            $table->string('work_phone', 20)->nullable();
            $table->string('first_day_note', 500)->nullable();
            $table->uuid('onboarding_job_id')->nullable();
            $table->uuid('leaving_job_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'start_date']);
            $table->index(['group_id', 'manager_id']);
            $table->index(['invitation_id']);
        });
        Rls::enable('staff_records', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_records');
    }
};
