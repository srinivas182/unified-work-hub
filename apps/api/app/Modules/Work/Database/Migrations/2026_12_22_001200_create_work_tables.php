<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jobs and tasks (Sprint 7, ADR-0022). Every table is company-scoped and
 * guest-aware: guests see only jobs shared with them, and never internal notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Job types and their statuses are data (ADR-0008): group-wide or per company.
        Schema::create('work_job_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->string('key', 40);
            $table->string('name', 60);
            $table->jsonb('statuses'); // [{key, name, category: open|active|done|cancelled}]
            $table->string('default_status', 40);
            $table->boolean('is_default')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX work_job_types_key_unique ON work_job_types (group_id, company_id, key) NULLS NOT DISTINCT');
        Rls::enable('work_job_types', companyScoped: true, groupWideRows: true);

        Schema::create('work_counters', function (Blueprint $table): void {
            $table->uuid('company_id')->primary();
            $table->uuid('group_id');
            $table->string('prefix', 6);
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();
        });
        Rls::enable('work_counters', companyScoped: true);

        Schema::create('work_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_type_id')->constrained('work_job_types');
            $table->unsignedInteger('number');
            $table->string('reference', 20); // e.g. EKA-42
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 40);
            $table->string('status_category', 12); // open, active, done, cancelled
            $table->string('priority', 10)->default('normal'); // low, normal, high, urgent
            $table->uuid('owner_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->jsonb('custom_fields')->default('{}');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['group_id', 'company_id', 'status_category', 'due_at']);
            $table->index(['group_id', 'owner_id', 'status_category']);
        });
        Rls::enable('work_jobs', companyScoped: true);
        Rls::guestAware('work_jobs');
        DB::statement("CREATE INDEX work_jobs_search ON work_jobs USING gin (to_tsvector('simple', coalesce(reference, '') || ' ' || title))");

        Schema::create('work_job_watchers', function (Blueprint $table): void {
            $table->id();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->timestamps();
            $table->unique(['job_id', 'user_id']);
            $table->index(['group_id', 'user_id']);
        });
        Rls::enable('work_job_watchers', companyScoped: true);
        Rls::guestAware('work_job_watchers', 'job_id');

        Schema::create('work_job_comments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->uuid('author_id')->nullable();
            $table->string('author_name', 120)->nullable();
            $table->text('body');
            $table->string('visibility', 10)->default('everyone'); // everyone, internal
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['job_id', 'created_at']);
        });
        Rls::enable('work_job_comments', companyScoped: true);
        Rls::guestAware('work_job_comments', 'job_id');

        Schema::create('work_job_attachments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->uuid('comment_id')->nullable();
            $table->uuid('uploaded_by')->nullable();
            $table->string('name', 200);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->string('path', 400);
            $table->string('visibility', 10)->default('everyone');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['job_id', 'created_at']);
        });
        Rls::enable('work_job_attachments', companyScoped: true);
        Rls::guestAware('work_job_attachments', 'job_id');

        Schema::create('work_job_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_name', 120)->nullable();
            $table->string('type', 30);
            $table->jsonb('data')->default('{}');
            $table->string('visibility', 10)->default('everyone');
            $table->timestampTz('occurred_at', 3)->useCurrent();
            $table->index(['job_id', 'occurred_at']);
        });
        Rls::enable('work_job_activities', companyScoped: true);
        Rls::guestAware('work_job_activities', 'job_id');

        // Guests never see internal notes, files or activity, even if the app forgets to filter.
        foreach (['work_job_comments', 'work_job_attachments', 'work_job_activities'] as $table) {
            DB::statement(<<<SQL
                CREATE POLICY guest_internal ON "{$table}" AS RESTRICTIVE
                  USING (
                    NOT coalesce(company_id = ANY (string_to_array(NULLIF(current_setting('app.guest_company_ids', true), ''), ',')::uuid[]), false)
                    OR visibility = 'everyone'
                  )
                SQL);
        }

        // Saved views: personal (user_id set) or shared with a company or the group.
        Schema::create('work_saved_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->string('name', 60);
            $table->string('layout', 10); // list, board, timeline
            $table->jsonb('filters')->default('{}');
            $table->timestamps();
            $table->index(['group_id', 'user_id']);
        });
        Rls::enable('work_saved_views', companyScoped: true, groupWideRows: true);

        // Jobs shared with someone who hasn't accepted their guest invitation yet.
        Schema::create('work_job_guest_invitations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('job_id')->constrained('work_jobs')->cascadeOnDelete();
            $table->uuid('invitation_id');
            $table->timestamps();
            $table->unique(['job_id', 'invitation_id']);
            $table->index('invitation_id');
        });
        Rls::enable('work_job_guest_invitations', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['work_job_guest_invitations', 'work_saved_views', 'work_job_activities', 'work_job_attachments', 'work_job_comments', 'work_job_watchers', 'work_jobs', 'work_counters', 'work_job_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
