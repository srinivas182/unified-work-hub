<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 54C (ADR-0153): a change to where someone is paid waits for a second
 * person. The new details are kept encrypted until approved. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_employees', function (Blueprint $table): void {
            $table->text('pending_bank')->nullable();
            $table->uuid('pending_bank_by')->nullable();
            $table->timestampTz('pending_bank_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pay_employees', function (Blueprint $table): void {
            $table->dropColumn(['pending_bank', 'pending_bank_by', 'pending_bank_at']);
        });
    }
};
