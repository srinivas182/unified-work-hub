<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks inside a job (Sprint 20B, ADR-0037): a checklist with an owner and
 * a due date per line, ticked off by the person doing it. Workflow "task"
 * steps add lines here instead of making separate jobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_job_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->string('title', 200);
            $table->uuid('owner_id')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->uuid('created_by')->nullable();
            $table->string('source_module', 40)->nullable(); // e.g. workflows
            $table->uuid('source_id')->nullable();
            $table->timestamps();
            $table->index(['job_id', 'position']);
            $table->index(['group_id', 'owner_id', 'done_at']);
        });
        Rls::enable('work_job_tasks', companyScoped: true);
        Rls::guestAware('work_job_tasks', 'job_id');
    }

    public function down(): void
    {
        Schema::dropIfExists('work_job_tasks');
    }
};
