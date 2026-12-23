<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 27B (ADR-0068): the construction site: variations the client approves
 * from a link, daily site logs (sent from a phone, also without signal), snags
 * closed with an "after" photo and signed off by the client, and safety
 * inspections whose failed items become jobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_variations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->unsignedInteger('number');
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedSmallInteger('extra_days')->default(0);
            $table->string('status', 10)->default('draft'); // draft, sent, approved, declined
            $table->jsonb('photos')->default('[]');
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_by_name', 120)->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->uuid('invoice_id')->nullable();
            $table->uuid('created_by');
            $table->timestamps();
            $table->unique(['group_id', 'job_id', 'number']);
        });
        Rls::enable('site_variations', companyScoped: true);

        Schema::create('site_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->date('log_date');
            $table->string('weather', 16)->nullable(); // sunny, cloudy, rain, storm, wind, hot, cold
            $table->smallInteger('temp_c')->nullable();
            $table->jsonb('crew')->default('[]'); // [{user_id, name, minutes}]
            $table->text('deliveries')->nullable();
            $table->text('work_done')->nullable();
            $table->text('issues')->nullable();
            $table->jsonb('photos')->default('[]');
            $table->uuid('client_ref')->nullable(); // the phone's own id, so a resend adds it once
            $table->uuid('created_by');
            $table->timestamps();
            $table->unique(['group_id', 'client_ref']);
            $table->index(['group_id', 'job_id', 'log_date']);
        });
        Rls::enable('site_logs', companyScoped: true);

        Schema::create('site_snags', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->unsignedInteger('number');
            $table->string('title', 160);
            $table->string('location', 120)->nullable();
            $table->uuid('assignee_id')->nullable();
            $table->string('status', 8)->default('open'); // open, fixed
            $table->string('before_path')->nullable();
            $table->string('after_path')->nullable();
            $table->timestamp('fixed_at')->nullable();
            $table->uuid('fixed_by')->nullable();
            $table->uuid('created_by');
            $table->timestamps();
            $table->unique(['group_id', 'job_id', 'number']);
        });
        Rls::enable('site_snags', companyScoped: true);

        Schema::create('site_signoffs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->string('token_hash', 64)->unique();
            $table->string('signed_name', 120)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->jsonb('snapshot')->nullable(); // the snags as they were when signed
            $table->uuid('created_by');
            $table->timestamps();
        });
        Rls::enable('site_signoffs', companyScoped: true);

        Schema::create('site_checklists', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 120);
            $table->jsonb('items'); // list of strings
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Rls::enable('site_checklists', companyScoped: true);

        Schema::create('site_inspections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->string('checklist', 120);
            $table->jsonb('results'); // [{item, result: pass|fail|na, note, photo, job_id}]
            $table->unsignedSmallInteger('failed')->default(0);
            $table->uuid('done_by');
            $table->timestamps();
        });
        Rls::enable('site_inspections', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['site_inspections', 'site_checklists', 'site_signoffs', 'site_snags', 'site_logs', 'site_variations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
