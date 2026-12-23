<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 24B (ADR-0055): timesheets. Time is logged against jobs (or as
 * general time) with a phone or web timer, or typed into a weekly grid. A
 * week is sent for approval through the Approvals module and locked once sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_sheets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->date('week_start'); // Monday, South African calendar
            $table->string('status', 12)->default('open'); // open, submitted, approved, returned
            $table->uuid('approval_request_id')->nullable();
            $table->unsignedInteger('total_minutes')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'user_id', 'week_start']);
            $table->index(['group_id', 'company_id', 'week_start']);
        });
        Rls::enable('time_sheets', companyScoped: true);

        Schema::create('time_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->uuid('job_id')->nullable();
            $table->uuid('client_id')->nullable();
            $table->date('worked_on');
            $table->unsignedInteger('minutes')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->boolean('billable')->default(false);
            $table->string('note', 500)->nullable();
            $table->string('source', 10); // timer, grid, phone
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'user_id', 'worked_on']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('time_entries', companyScoped: true);
        // One running timer per person (in any company).
        DB::statement('CREATE UNIQUE INDEX time_entries_one_running ON time_entries (group_id, user_id) WHERE started_at IS NOT NULL AND ended_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('time_sheets');
    }
};
