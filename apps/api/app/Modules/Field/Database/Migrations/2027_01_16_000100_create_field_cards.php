<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 42B (ADR-0119): job cards as data (the questions a technician
 * answers on site, per job type) and each visit's filled-in card, with its
 * photos and the client's signature.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_card_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 80);
            $table->string('job_type_key', 60)->nullable(); // null: any job type
            $table->jsonb('fields')->default('[]');
            $table->string('signature', 10)->default('required'); // required, optional, off
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('field_card_templates', companyScoped: true);

        Schema::create('field_visit_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('visit_id')->unique();
            $table->string('template_name', 80);
            $table->jsonb('fields')->default('[]'); // the questions as they were when it was filled in
            $table->jsonb('answers')->default('{}');
            $table->jsonb('photos')->default('[]'); // [{path, field}]
            $table->text('signature')->nullable(); // SVG path data, digits and M/L only
            $table->string('signed_by', 120)->nullable();
            $table->uuid('submitted_by');
            $table->uuid('client_ref')->nullable();
            $table->timestampTz('submitted_at');
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'submitted_at']);
        });
        DB::statement('CREATE UNIQUE INDEX field_visit_reports_client_ref ON field_visit_reports (company_id, client_ref) WHERE client_ref IS NOT NULL');
        Rls::enable('field_visit_reports', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('field_visit_reports');
        Schema::dropIfExists('field_card_templates');
    }
};
