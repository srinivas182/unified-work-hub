<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 21C (ADR-0045): a sales pipeline per company. Stages carry a chance
 * of winning, when a deal counts as stuck, and when to remind the owner.
 * Money is in minor units with its currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_stages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 60);
            $table->unsignedSmallInteger('position');
            $table->string('kind', 6)->default('open'); // open, won, lost
            $table->unsignedTinyInteger('probability')->default(0); // percent
            $table->unsignedSmallInteger('stuck_after_days')->nullable();
            $table->unsignedSmallInteger('remind_after_days')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'position']);
        });
        Rls::enable('sales_stages', companyScoped: true);

        Schema::create('sales_deals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('stage_id')->constrained('sales_stages');
            $table->uuid('client_id')->nullable();
            $table->string('title', 160);
            $table->bigInteger('value_minor')->default(0);
            $table->char('currency', 3)->default('ZAR');
            $table->uuid('owner_id')->nullable();
            $table->date('expected_close_on')->nullable();
            $table->string('status', 6)->default('open'); // open, won, lost
            $table->string('lost_reason', 200)->nullable();
            $table->string('source_module', 30)->nullable();
            $table->uuid('source_id')->nullable();
            $table->timestampTz('stage_entered_at');
            $table->timestampTz('last_activity_at');
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status', 'stage_id']);
            $table->index(['group_id', 'client_id']);
        });
        Rls::enable('sales_deals', companyScoped: true);

        // Which workspaces have a follow-up due (ids and times only, no RLS),
        // so the scheduler knows whom to wake without reading any business data.
        Schema::create('sales_reminders_due', function (Blueprint $table): void {
            $table->uuid('deal_id')->primary();
            $table->uuid('group_id');
            $table->timestampTz('remind_at');
            $table->index('remind_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_reminders_due');
        Rls::disable('sales_deals');
        Schema::dropIfExists('sales_deals');
        Rls::disable('sales_stages');
        Schema::dropIfExists('sales_stages');
    }
};
