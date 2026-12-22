<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Request routing (Sprint 16, ADR-0031). Rules and settings belong to the
 * group; skills to a company. `routing_requests` records what happened to
 * each new request arriving in the group's inbox (routed, split, waiting in
 * triage, sorted by hand, dismissed) and why. `routing_checks` holds only
 * ids and times for the scheduler (no RLS), like the other modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routing_settings', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->boolean('auto_route')->default(true); // false = every request waits in triage with a suggestion
            $table->boolean('known_clients_first')->default(true);
            $table->unsignedSmallInteger('triage_minutes')->default(60); // working minutes before escalation
            $table->timestamps();
        });
        Rls::enable('routing_settings');

        Schema::create('routing_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('name', 80);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->jsonb('channels')->default('[]'); // email, whatsapp; empty = any
            $table->jsonb('mailbox_ids')->default('[]'); // empty = any
            $table->jsonb('words')->default('[]'); // any of these words or phrases; empty = any
            $table->jsonb('targets'); // [{company_id, assign: {strategy, role?, skill?}}]
            $table->string('pick', 10)->default('all'); // all, turns, workload
            $table->timestamps();
            $table->index(['group_id', 'position']);
        });
        Rls::enable('routing_rules');

        Schema::create('routing_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('conversation_id')->unique();
            $table->string('status', 10); // routed, split, triage, sorted, dismissed
            $table->string('reason', 500);
            $table->jsonb('suggested')->default('[]'); // company ids the rules pointed to
            $table->jsonb('company_ids')->default('[]');
            $table->jsonb('job_ids')->default('[]');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'status', 'created_at']);
        });
        Rls::enable('routing_requests');

        Schema::create('routing_checks', function (Blueprint $table): void {
            $table->uuid('request_id')->primary();
            $table->uuid('group_id');
            $table->timestamp('check_at');
            $table->index('check_at');
        });

        Schema::create('routing_turns', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->string('key', 140);
            $table->unsignedInteger('position')->default(0);
            $table->primary(['group_id', 'key']);
        });
        Rls::enable('routing_turns');

        Schema::create('routing_skills', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->string('skill', 40);
            $table->timestamp('created_at')->nullable();
            $table->unique(['company_id', 'user_id', 'skill']);
            $table->index(['company_id', 'skill']);
        });
        Rls::enable('routing_skills', companyScoped: true);
    }

    public function down(): void
    {
        foreach (['routing_skills', 'routing_turns', 'routing_requests', 'routing_rules', 'routing_settings'] as $table) {
            Rls::disable($table);
        }
        Schema::dropIfExists('routing_skills');
        Schema::dropIfExists('routing_turns');
        Schema::dropIfExists('routing_checks');
        Schema::dropIfExists('routing_requests');
        Schema::dropIfExists('routing_rules');
        Schema::dropIfExists('routing_settings');
    }
};
