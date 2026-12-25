<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 40A (ADR-0112): stock. Items, the places they're kept (a store, a
 * van, a site), how many are in each place, and every movement that changed
 * it. Quantities are in thousandths so 2.5 m of cable is 2500; money is in
 * cents, excluding VAT.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('sku', 40);
            $table->string('name', 160);
            $table->string('unit', 20)->default('each');
            $table->string('barcode', 64)->nullable();
            $table->string('category', 60)->nullable();
            $table->bigInteger('cost_minor')->default(0); // average cost each, excluding VAT
            $table->bigInteger('sell_price_minor')->nullable();
            $table->uuid('supplier_id')->nullable(); // the group's preferred supplier (Purchasing)
            $table->string('supplier_name', 160)->nullable();
            $table->bigInteger('reorder_level_milli')->nullable(); // across every place
            $table->bigInteger('reorder_to_milli')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('archived')->default(false);
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'sku']);
            $table->index(['group_id', 'company_id', 'archived']);
        });
        Rls::enable('stock_items', companyScoped: true);
        DB::statement('CREATE UNIQUE INDEX stock_items_barcode ON stock_items (company_id, barcode) WHERE barcode IS NOT NULL');

        Schema::create('stock_locations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 80);
            $table->string('kind', 10)->default('store'); // store, van, site
            $table->uuid('holder_id')->nullable(); // who drives the van or looks after the store
            $table->boolean('archived')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });
        Rls::enable('stock_locations', companyScoped: true);

        Schema::create('stock_levels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('item_id')->constrained('stock_items')->cascadeOnDelete();
            $table->foreignUuid('location_id')->constrained('stock_locations')->cascadeOnDelete();
            $table->bigInteger('on_hand_milli')->default(0);
            $table->bigInteger('min_milli')->nullable(); // this place's own reorder level (a van's float)
            $table->bigInteger('max_milli')->nullable(); // fill it back up to this
            $table->timestampTz('counted_at')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'location_id']);
            $table->index(['company_id', 'location_id']);
        });
        Rls::enable('stock_levels', companyScoped: true);

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('item_id');
            $table->uuid('location_id');
            $table->string('kind', 12); // received, used, returned, moved_in, moved_out, adjusted, counted
            $table->bigInteger('quantity_milli'); // + in, − out
            $table->bigInteger('unit_cost_minor')->default(0);
            $table->bigInteger('value_minor')->default(0); // quantity × cost, signed
            $table->bigInteger('on_hand_after_milli');
            $table->uuid('job_id')->nullable();
            $table->uuid('order_id')->nullable(); // purchase order (Purchasing)
            $table->uuid('receipt_id')->nullable(); // goods received (Purchasing)
            $table->uuid('pair_id')->nullable(); // the other side of a move
            $table->string('reason', 200)->nullable();
            $table->uuid('by_user')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at');
            $table->index(['company_id', 'item_id', 'occurred_at']);
            $table->index(['company_id', 'job_id']);
            $table->index(['company_id', 'receipt_id']);
        });
        // Order of entry, for history within the same instant.
        DB::statement('ALTER TABLE stock_movements ADD COLUMN seq bigserial');
        Rls::enable('stock_movements', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('stock_items');
    }
};
