<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * "Remove client" archives instead of deleting, so contacts, the timeline
 * and the links from jobs, quotes and invoices stay. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->timestampTz('archived_at')->nullable();
            $table->uuid('archived_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn(['archived_at', 'archived_by']);
        });
    }
};
