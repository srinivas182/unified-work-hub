<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approvals (Sprint 11, ADR-0026): rules saying who approves what (per
 * company or for the whole group), requests, and one decision row per
 * approver per step. Quick-approval links are stored only as hashes.
 * `approval_checks` holds only ids and times for the scheduler (no RLS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = every company in the group
            $table->string('name', 80);
            $table->string('subject_type', 20)->nullable(); // quote, purchase, expense, discount, leave, contract, other; null = any
            $table->bigInteger('min_amount')->nullable(); // minor units; applies from this amount up
            $table->string('currency', 3)->default('ZAR');
            $table->jsonb('steps'); // [{name, approvers: [{kind: role|user, role?, id?}], mode: any|all, remind_after_minutes, escalate_after_minutes, escalate_to: [...]}]
            $table->bigInteger('quick_approve_limit')->nullable(); // above this, approve only in the app (signed in); null = no limit
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('approval_rules', companyScoped: true, groupWideRows: true);

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('rule_id')->nullable()->constrained('approval_rules')->nullOnDelete();
            $table->string('subject_type', 20);
            $table->string('title', 200);
            $table->text('details')->nullable();
            $table->bigInteger('amount')->nullable();
            $table->string('currency', 3)->default('ZAR');
            $table->uuid('job_id')->nullable();
            $table->string('source_module', 30)->nullable(); // module that asked, e.g. "work"
            $table->uuid('source_id')->nullable();
            $table->uuid('requested_by');
            $table->string('status', 12)->default('pending'); // pending, approved, rejected, cancelled
            $table->unsignedTinyInteger('current_step')->default(0);
            $table->jsonb('steps'); // snapshot of the rule's steps
            $table->bigInteger('quick_approve_limit')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status']);
            $table->index('job_id');
            $table->index('requested_by');
        });
        Rls::enable('approval_requests', companyScoped: true);

        Schema::create('approval_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->unsignedTinyInteger('step');
            $table->uuid('approver_id');
            $table->string('status', 10)->default('waiting'); // waiting, approved, rejected, skipped
            $table->boolean('escalated_to')->default(false); // added because the step waited too long
            $table->string('token_hash', 64)->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('channel', 10)->nullable(); // app, email, whatsapp
            $table->text('comment')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['request_id', 'step']);
            $table->index(['approver_id', 'status']);
            $table->unique('token_hash');
        });
        Rls::enable('approval_decisions', companyScoped: true);

        Schema::create('approval_checks', function (Blueprint $table): void {
            $table->uuid('decision_id')->primary();
            $table->uuid('group_id');
            $table->timestamp('check_at');
            $table->index('check_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_checks');
        Schema::dropIfExists('approval_decisions');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_rules');
    }
};
