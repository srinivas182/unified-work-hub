<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 21B (ADR-0044): one page per client. People at the client
 * (contacts), what happened with them (notes, calls, visits, meetings),
 * and whether the whole group sees the client or only the companies that
 * serve them. Only what's needed to work with a client (POPIA).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->boolean('shared')->default(true);
            $table->timestampTz('last_contact_at')->nullable();
        });
        Schema::create('client_contacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('role', 80)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('phone', 32)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'client_id']);
        });
        Rls::enable('client_contacts');
        Schema::create('client_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('client_id')->constrained('clients')->cascadeOnDelete();
            $table->uuid('company_id')->nullable();
            $table->string('kind', 12); // note, call, visit, meeting
            $table->text('body');
            $table->timestampTz('happened_at');
            $table->uuid('created_by');
            $table->timestamps();
            $table->index(['group_id', 'client_id', 'happened_at']);
        });
        Rls::enable('client_activities');
    }

    public function down(): void
    {
        Rls::disable('client_activities');
        Schema::dropIfExists('client_activities');
        Rls::disable('client_contacts');
        Schema::dropIfExists('client_contacts');
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn(['shared', 'last_contact_at']);
        });
    }
};
