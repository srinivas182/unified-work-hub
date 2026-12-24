<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 29D (ADR-0077): an invoice can be for WhatsApp credit, split between companies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_invoices', function (Blueprint $table): void {
            $table->jsonb('credit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hq_invoices', function (Blueprint $table): void {
            $table->dropColumn('credit');
        });
    }
};
