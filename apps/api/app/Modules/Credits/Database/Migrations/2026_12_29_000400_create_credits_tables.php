<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Sprint 29D (ADR-0077): WhatsApp credit in rand for each company, and a record of every charge. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credits_wallets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null: the group's own inbox
            $table->bigInteger('balance_minor')->default(0);
            $table->bigInteger('low_alert_minor')->default(5000);
            $table->bigInteger('auto_topup_minor')->nullable();
            $table->timestampTz('alerted_at')->nullable();
            $table->timestampTz('auto_topup_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("CREATE UNIQUE INDEX credits_wallets_owner ON credits_wallets (group_id, coalesce(company_id, '00000000-0000-0000-0000-000000000000'::uuid))");
        Rls::enable('credits_wallets', companyScoped: true, groupWideRows: true);

        Schema::create('credits_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->uuid('wallet_id')->index();
            $table->string('kind', 10); // topup, charge, free, move
            $table->string('category', 16)->nullable(); // marketing, utility, authentication, service
            $table->string('market', 2)->nullable(); // ZA or XX (other countries)
            $table->string('phone_number_id', 40)->nullable();
            $table->bigInteger('amount_minor'); // + top-up or move in, - charge or move out
            $table->bigInteger('balance_after_minor');
            $table->string('reference', 120);
            $table->string('note', 160)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['group_id', 'wallet_id', 'reference']);
            $table->index(['group_id', 'wallet_id', 'created_at']);
        });
        Rls::enable('credits_entries', companyScoped: true, groupWideRows: true);

        // Workspaces with a wallet, for the monthly statement run (no workspace context yet, no personal data).
        Schema::create('credits_groups', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credits_groups');
        Schema::dropIfExists('credits_entries');
        Schema::dropIfExists('credits_wallets');
    }
};
