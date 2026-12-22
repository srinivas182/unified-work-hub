<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 20G (ADR-0042): recurring jobs and checklist templates.
 *
 * - work_task_templates: a named checklist a company reuses ("Site survey").
 * - work_recurring_jobs: a job made again every N days, weeks or months,
 *   optionally with a checklist template.
 * - work_recurring_due: only ids and times for the scheduler (no RLS), like
 *   approval_checks; the work itself runs inside the workspace's context.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_task_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 80);
            $table->jsonb('tasks'); // [{title, due_days|null}]
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('work_task_templates', companyScoped: true);

        Schema::create('work_recurring_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->uuid('job_type_id')->nullable();
            $table->string('priority', 10)->default('normal');
            $table->uuid('owner_id')->nullable();
            $table->uuid('template_id')->nullable();
            $table->unsignedSmallInteger('every')->default(1);
            $table->string('unit', 5); // day | week | month
            $table->unsignedSmallInteger('due_after_days')->nullable();
            $table->timestamp('next_run_at');
            $table->boolean('active')->default(true);
            $table->uuid('last_job_id')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('work_recurring_jobs', companyScoped: true);

        Schema::create('work_recurring_due', function (Blueprint $table): void {
            $table->uuid('recurring_job_id')->primary();
            $table->uuid('group_id');
            $table->timestamp('run_at');
            $table->index('run_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_recurring_due');
        Rls::disable('work_recurring_jobs');
        Schema::dropIfExists('work_recurring_jobs');
        Rls::disable('work_task_templates');
        Schema::dropIfExists('work_task_templates');
    }
};
