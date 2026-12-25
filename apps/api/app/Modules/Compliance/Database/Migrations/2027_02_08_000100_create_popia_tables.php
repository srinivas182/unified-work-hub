<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 44B (ADR-0125): POPIA records per company (each company is its own
 * responsible party): the Information Officer and registration, the register
 * of processing, requests from people (30 days, extendable once by 30), and
 * security compromises reported to the Information Regulator and the people
 * affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('popia_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->uuid('officer_id')->nullable();
            $table->jsonb('deputy_ids')->default('[]');
            $table->date('registered_on')->nullable(); // with the Information Regulator
            $table->string('registration_ref', 60)->nullable();
            $table->date('paia_manual_on')->nullable(); // when the PAIA manual was last updated
            $table->string('paia_manual_url', 300)->nullable();
            $table->timestamps();
        });
        Rls::enable('popia_profiles', companyScoped: true);

        Schema::create('popia_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 120);
            $table->string('purpose', 300);
            $table->string('people', 160); // whose information: staff, clients, job applicants
            $table->jsonb('kinds')->default('[]'); // contact, identity, financial, health, ...
            $table->string('basis', 20); // consent, contract, legal, legitimate, vital, public
            $table->string('shared_with', 300)->nullable();
            $table->string('outside_sa', 160)->nullable(); // where, when it leaves South Africa
            $table->string('kept_for', 160)->nullable();
            $table->string('safeguards', 300)->nullable();
            $table->uuid('owner_id')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('popia_activities', companyScoped: true);

        Schema::create('popia_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 12); // access, correction, deletion, objection, paia
            $table->string('requester', 160);
            $table->string('contact', 160)->nullable();
            $table->text('details')->nullable();
            $table->date('received_on');
            $table->date('due_on');
            $table->string('extended_reason', 300)->nullable();
            $table->string('status', 10)->default('open'); // open, done, refused
            $table->text('outcome')->nullable();
            $table->uuid('job_id')->nullable();
            $table->jsonb('alerts_done')->default('[]');
            $table->uuid('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status', 'due_on']);
        });
        Rls::enable('popia_requests', companyScoped: true);

        Schema::create('popia_breaches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->timestamp('found_at');
            $table->text('what_happened');
            $table->jsonb('kinds')->default('[]');
            $table->unsignedInteger('people_affected')->nullable();
            $table->text('contained')->nullable(); // what was done to stop it
            $table->timestamp('regulator_at')->nullable();
            $table->string('regulator_ref', 60)->nullable();
            $table->timestamp('people_told_at')->nullable();
            $table->string('people_told_how', 160)->nullable();
            $table->uuid('job_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'found_at']);
        });
        Rls::enable('popia_breaches', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['popia_breaches', 'popia_requests', 'popia_activities', 'popia_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
