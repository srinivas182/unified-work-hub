<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Workflows (Sprint 13, ADR-0028): workflows as data (ADR-0008) with
 * versions. A published version can never change (database trigger); each
 * run is pinned to the version it started on. `wf_wakeups` holds only ids
 * and times for the scheduler (no RLS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wf_workflows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = every company in the group
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->string('status', 10)->default('draft'); // draft, on, off
            $table->uuid('active_version_id')->nullable();
            $table->string('template_key', 60)->nullable(); // starter it was made from
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status']);
        });
        Rls::enable('wf_workflows', companyScoped: true, groupWideRows: true);

        Schema::create('wf_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('workflow_id')->constrained('wf_workflows')->cascadeOnDelete();
            $table->unsignedInteger('number')->nullable(); // null while it's the draft
            $table->jsonb('definition');
            $table->string('notes', 500)->nullable();
            $table->uuid('edited_by')->nullable();
            $table->uuid('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['workflow_id', 'number']);
        });
        Rls::enable('wf_versions', companyScoped: true, groupWideRows: true);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION wf_versions_frozen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              IF OLD.published_at IS NOT NULL THEN
                RAISE EXCEPTION 'A published workflow version can''t be changed';
              END IF;
              RETURN NEW;
            END $$
            SQL);
        DB::statement('CREATE TRIGGER wf_versions_frozen BEFORE UPDATE ON wf_versions FOR EACH ROW EXECUTE FUNCTION wf_versions_frozen()');

        Schema::create('wf_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('workflow_id')->constrained('wf_workflows')->cascadeOnDelete();
            $table->foreignUuid('version_id')->constrained('wf_versions');
            $table->uuid('job_id');
            $table->string('status', 10)->default('running'); // running, waiting, done, failed
            $table->string('current_step', 40)->nullable();
            $table->string('waiting_kind', 10)->nullable(); // approval, task, timer
            $table->uuid('waiting_ref')->nullable();
            $table->jsonb('context')->default('{}'); // the trigger event
            $table->uuid('started_by')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['job_id']);
            $table->index(['waiting_kind', 'waiting_ref']);
            $table->index(['group_id', 'workflow_id', 'created_at']);
        });
        Rls::enable('wf_runs', companyScoped: true);

        Schema::create('wf_run_steps', function (Blueprint $table): void {
            $table->id();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('run_id')->constrained('wf_runs')->cascadeOnDelete();
            $table->string('step_id', 40);
            $table->string('type', 12);
            $table->string('outcome', 20); // done, yes, no, waiting, approved, rejected, skipped, failed
            $table->string('summary', 500);
            $table->timestampTz('at', 3)->useCurrent();
            $table->index(['run_id', 'id']);
        });
        Rls::enable('wf_run_steps', companyScoped: true);

        Schema::create('wf_wakeups', function (Blueprint $table): void {
            $table->uuid('run_id')->primary();
            $table->uuid('group_id');
            $table->timestamp('wake_at');
            $table->index('wake_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wf_wakeups');
        Schema::dropIfExists('wf_run_steps');
        Schema::dropIfExists('wf_runs');
        DB::statement('DROP TRIGGER IF EXISTS wf_versions_frozen ON wf_versions');
        DB::statement('DROP FUNCTION IF EXISTS wf_versions_frozen()');
        Schema::dropIfExists('wf_versions');
        Schema::dropIfExists('wf_workflows');
    }
};
