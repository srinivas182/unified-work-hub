<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 29C (ADR-0076): paying for a package in rand by card or debit order, with VAT invoices. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_subscriptions', function (Blueprint $table): void {
            $table->date('period_start')->nullable();
            $table->date('next_charge_on')->nullable()->index();
            // A smaller package or fewer people waits for the next charge.
            $table->foreignUuid('pending_package_id')->nullable()->constrained('hq_packages');
            $table->unsignedInteger('pending_seats')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->date('past_due_since')->nullable();
        });

        // How a customer pays. Card and mandate tokens are the provider's, encrypted; never a card or account number.
        Schema::create('hq_billing_accounts', function (Blueprint $table): void {
            $table->foreignUuid('group_id')->primary()->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->string('method', 12)->default('none'); // none, card, debit_order
            $table->string('provider', 20)->nullable();
            $table->text('card_token')->nullable();
            $table->string('card_label', 60)->nullable(); // "Visa •••• 4081, expires 11/28"
            $table->text('mandate_token')->nullable();
            $table->string('mandate_status', 12)->nullable(); // pending, active, failed
            $table->string('mandate_label', 60)->nullable(); // "FNB •••• 1234"
            $table->string('email', 254);
            $table->string('billing_name', 160);
            $table->string('vat_number', 20)->nullable();
            $table->text('address')->nullable();
            $table->timestampsTz();
        });

        Schema::create('hq_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Invoice numbers run in order with no gaps reused (SARS): from this identity column.
            $table->bigInteger('seq')->generatedAs()->always()->unique();
            $table->string('number', 20)->nullable()->unique();
            $table->foreignUuid('group_id')->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->string('kind', 12); // first, renewal, change, card-check
            $table->date('period_start');
            $table->date('period_end');
            $table->jsonb('lines');
            $table->jsonb('change')->nullable(); // package and people to apply once paid
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('total_minor');
            $table->char('currency', 3)->default('ZAR');
            $table->string('status', 10)->default('open'); // open, paid, failed, void
            $table->string('method', 12)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->date('next_attempt_on')->nullable()->index();
            $table->string('failure', 200)->nullable();
            $table->string('provider_ref', 120)->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['group_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_invoices');
        Schema::dropIfExists('hq_billing_accounts');
        Schema::table('hq_subscriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pending_package_id');
            $table->dropColumn(['period_start', 'next_charge_on', 'pending_seats', 'cancel_at_period_end', 'past_due_since']);
        });
    }
};
