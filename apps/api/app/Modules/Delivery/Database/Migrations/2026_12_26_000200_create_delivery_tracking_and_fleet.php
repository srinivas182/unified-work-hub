<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 28B-2 (ADR-0072): the receiver's tracking link, and fleet paperwork
 * with reminders (licence disc, service, roadworthy; driving licence, PrDP).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_stops', function (Blueprint $table): void {
            $table->string('track_token_hash', 64)->nullable()->unique();
            $table->timestamp('tracking_sent_at')->nullable();
        });

        Schema::create('delivery_vehicles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('registration', 20);
            $table->string('description', 120)->nullable();
            $table->uuid('driver_id')->nullable();
            $table->date('disc_expires_on')->nullable();
            $table->date('service_due_on')->nullable();
            $table->date('roadworthy_expires_on')->nullable();
            $table->jsonb('reminded')->default('[]');
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'registration']);
        });
        Rls::enable('delivery_vehicles', companyScoped: true);

        Schema::create('delivery_driver_papers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('user_id');
            $table->date('licence_expires_on')->nullable();
            $table->string('licence_code', 8)->nullable();
            $table->date('prdp_expires_on')->nullable();
            $table->jsonb('reminded')->default('[]');
            $table->timestamps();
            $table->unique(['group_id', 'company_id', 'user_id']);
        });
        Rls::enable('delivery_driver_papers', companyScoped: true);

        // Which workspaces have a fleet reminder due (ids and dates only, read before a workspace is chosen).
        Schema::create('delivery_fleet_due', function (Blueprint $table): void {
            $table->uuid('item_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_fleet_due');
        Schema::dropIfExists('delivery_driver_papers');
        Schema::dropIfExists('delivery_vehicles');
        Schema::table('delivery_stops', function (Blueprint $table): void {
            $table->dropColumn(['track_token_hash', 'tracking_sent_at']);
        });
    }
};
