<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 32A (ADR-0086): each company's books and its chart of accounts.
 * Periods are months of the financial year, worked out from the year-end
 * month; closing a period moves the lock date forward.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_books', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('template', 30); // industry chart the books started from
            $table->unsignedTinyInteger('year_end_month'); // 1–12; February is common in South Africa
            $table->char('currency', 3)->default('ZAR');
            $table->date('starts_on'); // first day the books track; opening balances sit the day before
            $table->date('lock_date')->nullable(); // nothing dated on or before this can change
            $table->uuid('created_by');
            $table->timestamps();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('acc_books', companyScoped: true);

        Schema::create('acc_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('code', 10);
            $table->string('name', 80);
            $table->string('type', 10); // asset, liability, equity, income, expense
            $table->string('subtype', 24);
            $table->string('system_key', 30)->nullable(); // accounts the platform posts to by itself
            $table->string('description', 300)->nullable();
            $table->boolean('intercompany')->default(false); // money owed between companies in the group, removed on consolidation
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code']);
            $table->index(['group_id', 'company_id', 'type']);
        });
        Rls::enable('acc_accounts', companyScoped: true);
        DB::statement('CREATE UNIQUE INDEX acc_accounts_system_key ON acc_accounts (company_id, system_key) WHERE system_key IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_accounts');
        Schema::dropIfExists('acc_books');
    }
};
