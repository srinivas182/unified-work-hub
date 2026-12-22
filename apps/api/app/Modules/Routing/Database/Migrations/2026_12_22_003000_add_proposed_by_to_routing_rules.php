<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A rule a company proposed (e.g. from setup) waits off until a group admin approves it (ADR-0032). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routing_rules', function (Blueprint $table): void {
            $table->uuid('proposed_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('routing_rules', function (Blueprint $table): void {
            $table->dropColumn('proposed_by');
        });
    }
};
