<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 21A (ADR-0043): connections made with keys a company pastes into
 * the Integrations page (payment gateways, sending email). One per provider
 * for a company, or for the whole group when company_id is empty; a company's
 * own connection wins over the group's. Keys are encrypted at rest and never
 * leave the API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->string('provider', 40);
            $table->string('category', 30);
            $table->string('status', 20);
            $table->string('mode', 10)->default('live');
            $table->text('credentials');
            $table->json('settings');
            $table->timestampTz('last_tested_at')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->uuid('created_by');
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        // One connection per provider per company, and one group-wide one.
        DB::statement('CREATE UNIQUE INDEX integration_connections_scope_unique ON integration_connections (group_id, company_id, provider) NULLS NOT DISTINCT');
        Rls::enable('integration_connections', companyScoped: true, groupWideRows: true);
    }

    public function down(): void
    {
        Rls::disable('integration_connections');
        Schema::dropIfExists('integration_connections');
    }
};
