<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 44A (ADR-0124): compliance checks that repeat (daily fridge
 * temperatures, monthly fire equipment), done on a phone; a failed item
 * becomes a job to fix it; certificates and licences with expiry alerts.
 * compliance_due holds ids and dates only, for the morning run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_checklists', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 120);
            $table->string('place', 80)->nullable(); // where: Kitchen, Warehouse, Branch 2
            $table->jsonb('items'); // [{key, label, type: yes_no|number|text, min, max, unit, photo}]
            $table->string('every', 8)->default('month'); // day, week, month, quarter, year
            $table->uuid('assignee_id')->nullable(); // who does it (null: anyone who can do checks)
            $table->uuid('owner_id')->nullable(); // who fixes what fails, and hears about missed checks
            $table->date('next_due_on');
            $table->boolean('active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'active', 'next_due_on']);
        });
        Rls::enable('compliance_checklists', companyScoped: true);

        Schema::create('compliance_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('checklist_id');
            $table->string('checklist_name', 120);
            $table->date('due_on');
            $table->string('status', 8)->default('done'); // done, missed
            $table->jsonb('results')->default('[]'); // [{key, label, answer, ok, note, photo}]
            $table->unsignedSmallInteger('failed')->default(0);
            $table->jsonb('job_ids')->default('[]');
            $table->uuid('done_by')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('client_ref', 64)->nullable(); // the phone's id, so a resend doesn't double up
            $table->timestamps();
            $table->unique(['checklist_id', 'due_on']);
            $table->index(['group_id', 'company_id', 'due_on']);
        });
        Rls::enable('compliance_runs', companyScoped: true);

        Schema::create('compliance_certificates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 120);
            $table->string('kind', 24)->default('other');
            $table->string('reference', 80)->nullable();
            $table->string('issued_by', 120)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable(); // null: doesn't expire
            $table->unsignedSmallInteger('alert_days')->default(60);
            $table->uuid('owner_id')->nullable();
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->uuid('job_id')->nullable();
            $table->jsonb('alerts_done')->default('[]');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'expires_on']);
        });
        Rls::enable('compliance_certificates', companyScoped: true);

        // Which workspaces have something to look at in the morning, and when (ids and dates only, read before a workspace is chosen).
        Schema::create('compliance_due', function (Blueprint $table): void {
            $table->uuid('item_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        foreach (['compliance_due', 'compliance_certificates', 'compliance_runs', 'compliance_checklists'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
