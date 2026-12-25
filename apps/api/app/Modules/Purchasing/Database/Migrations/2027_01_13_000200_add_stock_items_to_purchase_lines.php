<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 40B (ADR-0113): a purchase line can name the stock item it buys, so
 * a reorder becomes a request and the delivery goes straight into stock.
 * Expand only: a nullable column, nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['purchasing_request_lines', 'purchasing_order_lines'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->uuid('stock_item_id')->nullable(); // Stock module's item; a reference, not a foreign key across modules
            });
        }
    }

    public function down(): void
    {
        foreach (['purchasing_request_lines', 'purchasing_order_lines'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->dropColumn('stock_item_id');
            });
        }
    }
};
