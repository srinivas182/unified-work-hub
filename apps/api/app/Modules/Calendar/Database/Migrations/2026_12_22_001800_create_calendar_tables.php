<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar (Sprint 10, ADR-0025): meetings and site visits (optionally on a
 * job), busy times brought in from people's own calendars, and the links
 * that keep both sides in step. Calendar connections are personal: only
 * their owner can read them, enforced by row-level security.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->string('kind', 12); // meeting, site_visit, external (busy time from someone's own calendar)
            $table->string('title', 200);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('all_day')->default(false);
            $table->string('location', 300)->nullable();
            $table->text('notes')->nullable(); // meeting notes, shared with the people invited
            $table->uuid('job_id')->nullable();
            $table->uuid('job_company_id')->nullable();
            $table->uuid('organiser_id');
            $table->jsonb('guests')->default('[]'); // people outside the workspace: [{name, email}]
            $table->string('source', 12)->default('hub'); // hub, microsoft, google
            $table->string('status', 12)->default('confirmed'); // confirmed, cancelled
            $table->timestamps();
            $table->index(['group_id', 'starts_at']);
            $table->index('job_id');
        });
        DB::statement("ALTER TABLE calendar_events ADD COLUMN attendee_ids uuid[] NOT NULL DEFAULT '{}'");
        DB::statement('CREATE INDEX calendar_events_attendees ON calendar_events USING gin (attendee_ids)');
        Rls::enable('calendar_events', companyScoped: true, groupWideRows: true);

        Schema::create('calendar_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('user_id');
            $table->string('provider', 12); // microsoft, google
            $table->string('address', 254);
            $table->text('credentials')->nullable(); // encrypted
            $table->text('sync_cursor')->nullable(); // encrypted
            $table->boolean('sync_deadlines')->default(true);
            $table->string('status', 20)->default('active'); // active, needs_reconnect
            $table->string('last_error', 300)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'user_id', 'provider']);
        });
        Rls::enable('calendar_connections');
        DB::statement(<<<'SQL'
            CREATE POLICY own_only ON calendar_connections AS RESTRICTIVE
              USING (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
              WITH CHECK (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
            SQL);

        // Which hub event or job deadline is which event in someone's own calendar.
        Schema::create('calendar_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('connection_id')->constrained('calendar_connections')->cascadeOnDelete();
            $table->uuid('event_id')->nullable();
            $table->uuid('job_id')->nullable(); // a job deadline sent to the calendar
            $table->string('external_id', 300);
            $table->string('fingerprint', 64)->nullable(); // what we last sent, to skip unchanged updates
            $table->timestamps();
            $table->unique(['connection_id', 'external_id']);
            $table->index(['connection_id', 'event_id']);
            $table->index(['connection_id', 'job_id']);
        });
        Rls::enable('calendar_links');
        DB::statement(<<<'SQL'
            CREATE POLICY own_only ON calendar_links AS RESTRICTIVE
              USING (EXISTS (SELECT 1 FROM calendar_connections c WHERE c.id = calendar_links.connection_id))
              WITH CHECK (EXISTS (SELECT 1 FROM calendar_connections c WHERE c.id = calendar_links.connection_id))
            SQL);

        // For the scheduler, which runs without a workspace: no personal data.
        Schema::create('calendar_sync_routes', function (Blueprint $table): void {
            $table->uuid('connection_id')->primary();
            $table->uuid('group_id');
            $table->uuid('user_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['calendar_sync_routes', 'calendar_links', 'calendar_connections', 'calendar_events'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
