<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 28A (ADR-0070): property management: units with their owner, leases
 * with reminders, repairs (contractor quote → owner approval over a limit →
 * fixed with a photo) and ingoing/outgoing inspections signed by both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_units', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('building', 120)->nullable();
            $table->string('label', 60);
            $table->string('address', 240)->nullable();
            $table->string('owner_name', 120)->nullable();
            $table->string('owner_phone', 20)->nullable();
            $table->string('owner_email', 190)->nullable();
            $table->unsignedBigInteger('approval_limit_minor')->default(200000);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'building']);
        });
        Rls::enable('property_units', companyScoped: true);

        Schema::create('property_leases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('unit_id');
            $table->string('tenant_name', 120);
            $table->string('tenant_phone', 20)->nullable();
            $table->string('tenant_email', 190)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('rent_minor');
            $table->unsignedBigInteger('deposit_minor')->default(0);
            $table->unsignedSmallInteger('escalation_bp')->default(0); // 800 = 8% a year
            $table->string('status', 8)->default('active'); // active, ended
            $table->jsonb('reminded')->default('[]'); // "kind:date" keys already sent
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'unit_id', 'status']);
        });
        Rls::enable('property_leases', companyScoped: true);

        // Which workspaces have a lease reminder due (read before a workspace is chosen, like work_key_date_due).
        Schema::create('property_lease_due', function (Blueprint $table): void {
            $table->uuid('lease_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });

        Schema::create('property_repairs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->uuid('unit_id');
            $table->string('contractor_name', 120)->nullable();
            $table->string('contractor_phone', 20)->nullable();
            $table->string('status', 14)->default('new'); // new, asked, quoted, waiting_owner, approved, declined, fixed
            $table->string('token_hash', 64)->nullable()->unique();
            $table->unsignedBigInteger('quote_minor')->nullable();
            $table->string('quote_note', 500)->nullable();
            $table->jsonb('quote_photos')->default('[]');
            $table->timestamp('quoted_at')->nullable();
            $table->string('owner_token_hash', 64)->nullable()->unique();
            $table->string('approved_by', 8)->nullable(); // limit, manager, owner
            $table->string('decided_by_name', 120)->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('fixed_note', 500)->nullable();
            $table->jsonb('fixed_photos')->default('[]');
            $table->timestamp('fixed_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'job_id']);
            $table->index(['group_id', 'unit_id']);
        });
        Rls::enable('property_repairs', companyScoped: true);

        Schema::create('property_inspections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('lease_id');
            $table->uuid('unit_id');
            $table->string('kind', 8); // ingoing, outgoing
            $table->uuid('compared_with')->nullable(); // the ingoing inspection an outgoing one compares against
            $table->jsonb('rooms')->default('[]'); // [{name, items: [{name, condition, note, photos: [path]}]}]
            $table->string('status', 12)->default('draft'); // draft, agent_signed, signed
            $table->string('agent_name', 120)->nullable();
            $table->uuid('agent_id')->nullable();
            $table->timestamp('agent_signed_at')->nullable();
            $table->string('tenant_name', 120)->nullable();
            $table->string('tenant_signed_how', 8)->nullable(); // phone (on the agent's phone), link
            $table->string('tenant_comment', 500)->nullable();
            $table->timestamp('tenant_signed_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->uuid('client_ref')->nullable(); // the phone's own id, so an offline resend adds it once
            $table->uuid('created_by');
            $table->timestamps();
            $table->unique(['group_id', 'client_ref']);
            $table->index(['group_id', 'lease_id', 'kind']);
        });
        Rls::enable('property_inspections', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('property_inspections');
        Schema::dropIfExists('property_repairs');
        Schema::dropIfExists('property_lease_due');
        Schema::dropIfExists('property_leases');
        Schema::dropIfExists('property_units');
    }
};
