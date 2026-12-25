<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 40B (ADR-0113): reorders. When an item gets down to its reorder
 * level (across the company, or in one place) a reorder opens: buy it, or
 * fill a van from the store. It closes when the stock is back up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_reorders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->uuid('location_id')->nullable(); // null: the company-wide level
            $table->string('kind', 10); // buy, fill (a van or site from a store)
            $table->string('state', 12)->default('open'); // open, requested, closed, dismissed
            $table->bigInteger('on_hand_milli'); // when it opened
            $table->bigInteger('suggested_milli');
            $table->uuid('request_id')->nullable(); // the purchase request (Purchasing)
            $table->string('request_number', 30)->nullable();
            $table->timestampTz('raised_at');
            $table->timestampTz('closed_at')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'state']);
        });
        Rls::enable('stock_reorders', companyScoped: true);
        // One live reorder per item and place.
        DB::statement("CREATE UNIQUE INDEX stock_reorders_live ON stock_reorders (item_id, coalesce(location_id, '00000000-0000-0000-0000-000000000000'::uuid)) WHERE state IN ('open', 'requested')");

        Schema::table('stock_locations', function (Blueprint $table): void {
            $table->boolean('receives_deliveries')->default(false); // purchase order deliveries go here
        });
    }

    public function down(): void
    {
        Schema::table('stock_locations', function (Blueprint $table): void {
            $table->dropColumn('receives_deliveries');
        });
        Schema::dropIfExists('stock_reorders');
    }
};
