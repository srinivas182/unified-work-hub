<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 23D (ADR-0053): protecting payments. Supplier bank details change
 * only after a second person phones the supplier on the number already on
 * file; duplicate supplier invoices are caught; invoices are matched to the
 * order and to what arrived, and a person must give a reason to go past a
 * warning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchasing_supplier_bank_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('supplier_id')->constrained('purchasing_suppliers')->cascadeOnDelete();
            $table->string('status', 12); // pending, verified, rejected, replaced
            $table->string('bank', 60);
            $table->string('account_holder', 160);
            $table->text('account_number'); // encrypted
            $table->string('account_last4', 4);
            $table->string('branch_code', 10)->nullable();
            $table->string('account_type', 12)->nullable(); // cheque, savings, transmission
            $table->string('requested_via', 10); // staff, portal
            $table->uuid('requested_by')->nullable();
            $table->string('requested_by_name', 160)->nullable();
            $table->uuid('letter_document_id')->nullable(); // bank confirmation letter
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('called_number', 30)->nullable(); // the number on file that was phoned
            $table->string('call_note', 500)->nullable();
            $table->timestamps();
            $table->index(['group_id', 'supplier_id', 'status']);
        });
        Rls::enable('purchasing_supplier_bank_accounts');

        Schema::table('purchasing_supplier_invoices', function (Blueprint $table): void {
            $table->string('file_hash', 64)->nullable();
            $table->string('number_key', 60)->nullable(); // invoice number without spaces, dashes or leading zeros
            $table->jsonb('overrides')->default('[]'); // warnings a person went past, with their reason
            $table->index(['group_id', 'supplier_id', 'number_key']);
            $table->index(['group_id', 'file_hash']);
        });

        Schema::table('purchasing_settings', function (Blueprint $table): void {
            $table->bigInteger('match_tolerance_minor')->default(100); // R1 either way counts as a match
        });
    }

    public function down(): void
    {
        Schema::table('purchasing_settings', fn (Blueprint $table) => $table->dropColumn('match_tolerance_minor'));
        Schema::table('purchasing_supplier_invoices', function (Blueprint $table): void {
            $table->dropIndex(['group_id', 'supplier_id', 'number_key']);
            $table->dropIndex(['group_id', 'file_hash']);
            $table->dropColumn(['file_hash', 'number_key', 'overrides']);
        });
        Rls::disable('purchasing_supplier_bank_accounts');
        Schema::dropIfExists('purchasing_supplier_bank_accounts');
    }
};
