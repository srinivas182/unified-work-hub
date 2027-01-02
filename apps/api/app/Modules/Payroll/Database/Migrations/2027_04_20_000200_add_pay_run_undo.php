<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Batch C (ADR-0171): undoing a finalised pay run. We note when payslip
 * emails went out and when the bank file was downloaded (after those, undo
 * is refused), and which books entry each finalising posted. Expand-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_runs', function (Blueprint $table): void {
            $table->timestamp('payslips_sent_at')->nullable();
            $table->timestamp('bank_file_at')->nullable();
            // The books entry's source id for this finalising: the run's id the first time, a new id after an undo.
            $table->uuid('posting_ref')->nullable();
            $table->unsignedSmallInteger('undo_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('pay_runs', fn (Blueprint $t) => $t->dropColumn(['payslips_sent_at', 'bank_file_at', 'posting_ref', 'undo_count']));
    }
};
