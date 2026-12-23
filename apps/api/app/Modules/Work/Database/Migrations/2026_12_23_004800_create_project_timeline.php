<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 24A (ADR-0054): projects you plan on a timeline. A project is a job
 * with jobs inside it; a job can wait for another (finish-to-start, with a
 * lag in days); milestones; a saved baseline to see what slipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_jobs', function (Blueprint $table): void {
            $table->uuid('parent_id')->nullable();
            $table->boolean('milestone')->default(false);
            $table->jsonb('baseline')->nullable(); // on a project: {saved_at, by, jobs: {id: {starts_at, due_at}}}
            $table->index(['group_id', 'parent_id']);
        });

        Schema::create('work_job_dependencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete(); // waits…
            $table->foreignUuid('depends_on_id')->constrained('work_jobs')->cascadeOnDelete(); // …for this one to finish
            $table->smallInteger('lag_days')->default(0);
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['job_id', 'depends_on_id']);
            $table->index(['group_id', 'depends_on_id']);
        });
        Rls::enable('work_job_dependencies', companyScoped: true);
    }

    public function down(): void
    {
        Rls::disable('work_job_dependencies');
        Schema::dropIfExists('work_job_dependencies');
        Schema::table('work_jobs', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'parent_id']);
            $table->dropColumn(['parent_id', 'milestone', 'baseline']);
        });
    }
};
