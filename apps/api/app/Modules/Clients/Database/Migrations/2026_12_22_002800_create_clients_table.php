<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The group's shared client list (Sprint 16, ADR-0031). One row per client
 * for the whole group, so every company recognises them; `home_company_id`
 * is the company that usually serves them (used by request routing).
 * Only what routing and contact need: name, email addresses, cell numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('name', 120);
            $table->jsonb('emails')->default('[]'); // lower-case addresses
            $table->jsonb('phones')->default('[]'); // +27… numbers
            $table->uuid('home_company_id')->nullable();
            $table->jsonb('company_ids')->default('[]'); // companies that serve them
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'name']);
        });
        DB::statement('CREATE INDEX clients_emails_gin ON clients USING gin (emails jsonb_path_ops)');
        DB::statement('CREATE INDEX clients_phones_gin ON clients USING gin (phones jsonb_path_ops)');
        Rls::enable('clients');
    }

    public function down(): void
    {
        Rls::disable('clients');
        Schema::dropIfExists('clients');
    }
};
