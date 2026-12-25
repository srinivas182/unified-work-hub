<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 43B (ADR-0122): contracts with clients and suppliers, when each
 * ends, the last day to give notice, whether it renews on its own, what it's
 * worth, the signed copy, and what happened. contracts_due holds ids and
 * dates only, for the morning run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('title', 160);
            $table->string('party_kind', 10)->default('supplier'); // client, supplier, other
            $table->uuid('client_id')->nullable();
            $table->string('party_name', 160);
            $table->string('reference', 60)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable(); // null: no end date
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->unsignedSmallInteger('alert_days')->default(30); // how early the owner gets the job to decide
            $table->string('renewal', 6)->default('manual'); // auto, manual, none
            $table->unsignedSmallInteger('renew_months')->default(12);
            $table->bigInteger('value_minor')->nullable();
            $table->string('value_period', 5)->default('year'); // once, month, year
            $table->uuid('owner_id')->nullable();
            $table->string('status', 10)->default('active'); // active, ending, ended
            $table->text('notes')->nullable();
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->uuid('job_id')->nullable(); // the open renewal job
            $table->jsonb('alerts_done')->default('[]');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status', 'ends_on']);
        });
        Rls::enable('contracts', companyScoped: true);

        Schema::create('contract_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('contract_id');
            $table->string('kind', 20); // added, changed, alert, renewed, auto_renewed, ending, ended, file
            $table->string('note', 300)->nullable();
            $table->uuid('by_user')->nullable();
            $table->timestamp('created_at');
            $table->index(['group_id', 'contract_id', 'created_at']);
        });
        Rls::enable('contract_events', companyScoped: true);

        // Which workspaces have a contract to look at, and when (ids and dates only, read before a workspace is chosen).
        Schema::create('contracts_due', function (Blueprint $table): void {
            $table->uuid('item_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts_due');
        Schema::dropIfExists('contract_events');
        Schema::dropIfExists('contracts');
    }
};
