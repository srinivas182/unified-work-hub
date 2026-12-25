<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 41B (ADR-0116): delivery vans move into Equipment (Assets), where
 * every vehicle lives. A moved van is archived here and remembers where it
 * went. Drivers' papers stay in Delivery. Expand only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_vehicles', function (Blueprint $table): void {
            $table->uuid('moved_to_asset_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_vehicles', function (Blueprint $table): void {
            $table->dropColumn('moved_to_asset_id');
        });
    }
};
