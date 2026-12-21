<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6 (ADR-0021): what HQ needs to see about each customer. Names and
 * seat counts only; no personal or business data leaves the cell.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->string('name', 120)->nullable()->after('slug');
            $table->unsignedInteger('paid_seats')->default(0);
            $table->unsignedInteger('guests')->default(0);
            $table->unsignedInteger('companies')->default(0);
            $table->timestamp('usage_reported_at')->nullable();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->dropIndex(['status']);
            $table->dropColumn(['name', 'paid_seats', 'guests', 'companies', 'usage_reported_at']);
        });
    }
};
