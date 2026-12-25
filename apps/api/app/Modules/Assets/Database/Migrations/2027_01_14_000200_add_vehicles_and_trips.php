<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 41B (ADR-0116): vehicles are assets with their papers (licence
 * disc, roadworthy, insurance) and a trip logbook that moves the odometer.
 * Expand only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->string('registration', 20)->nullable();
            $table->string('vin', 20)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->date('disc_expires_on')->nullable();
            $table->date('roadworthy_expires_on')->nullable();
            $table->date('insurance_expires_on')->nullable();
            $table->string('insurer', 80)->nullable();
            $table->jsonb('papers_done')->default('[]'); // which renewal jobs and reminders have been made, per expiry date
        });
        DB::statement('CREATE UNIQUE INDEX assets_registration ON assets (company_id, registration) WHERE registration IS NOT NULL');

        Schema::create('asset_trips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->uuid('driver_id');
            $table->date('trip_on');
            $table->string('from_place', 120);
            $table->string('to_place', 120);
            $table->string('purpose', 10); // business, private
            $table->string('reason', 200)->nullable(); // who was visited and why (SARS asks)
            $table->bigInteger('odometer_start');
            $table->bigInteger('odometer_end');
            $table->uuid('job_id')->nullable();
            $table->uuid('client_ref')->nullable(); // from a phone that was offline
            $table->timestampTz('created_at');
            $table->index(['company_id', 'asset_id', 'trip_on']);
            $table->index(['company_id', 'driver_id', 'trip_on']);
        });
        Rls::enable('asset_trips', companyScoped: true);
        DB::statement('CREATE UNIQUE INDEX asset_trips_client_ref ON asset_trips (company_id, client_ref) WHERE client_ref IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_trips');
        DB::statement('DROP INDEX IF EXISTS assets_registration');
        Schema::table('assets', function (Blueprint $table): void {
            $table->dropColumn(['registration', 'vin', 'year', 'disc_expires_on', 'roadworthy_expires_on', 'insurance_expires_on', 'insurer', 'papers_done']);
        });
    }
};
