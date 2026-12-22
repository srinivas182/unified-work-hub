<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Home (Sprint 12, ADR-0027): each person's morning summary choice (only
 * they can read it), and a small id-and-time table the scheduler uses to
 * find who is due a summary (no personal data, no RLS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_preferences', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('group_id');
            $table->boolean('morning_summary')->default(false);
            $table->string('channel', 10)->default('whatsapp'); // whatsapp, email
            $table->unsignedTinyInteger('hour')->default(7); // local time, weekdays
            $table->string('view', 10)->nullable(); // dashboard the summary is based on
            $table->timestamps();
        });
        Rls::enable('home_preferences');
        DB::statement(<<<'SQL'
            CREATE POLICY own_only ON home_preferences AS RESTRICTIVE
              USING (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
              WITH CHECK (user_id = NULLIF(current_setting('app.user_id', true), '')::uuid)
            SQL);

        Schema::create('home_summary_routes', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('group_id');
            $table->unsignedTinyInteger('hour');
            $table->date('last_sent_on')->nullable();
            $table->index('hour');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_summary_routes');
        Schema::dropIfExists('home_preferences');
    }
};
