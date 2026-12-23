<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 27A (ADR-0067): key dates on jobs (SARS deadlines, prescription
 * dates, court dates, filings) with reminders days ahead, and the scheduler's
 * bookkeeping table (ids and days only, no RLS) like recurring jobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_key_dates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->string('label', 160);
            $table->string('kind', 16)->default('other'); // sars, prescription, court, filing, other
            $table->date('due_on');
            $table->jsonb('remind_days'); // e.g. [14, 3, 1]
            $table->jsonb('reminded')->default('[]'); // days already sent
            $table->timestamp('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->uuid('created_by');
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'due_on']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('work_key_dates', companyScoped: true);

        Schema::create('work_key_date_due', function (Blueprint $table): void {
            $table->uuid('key_date_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_key_date_due');
        Schema::dropIfExists('work_key_dates');
    }
};
