<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Money safety (R1, ADR-0167): a charge whose answer got lost is checked again
 * (pending_ref), refunds and chargebacks from the provider are recorded on the
 * invoice, and owners are told before their saved card expires.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_invoices', function (Blueprint $table): void {
            $table->string('pending_ref', 120)->nullable(); // an attempt we're still confirming with the provider
            $table->bigInteger('refunded_minor')->default(0);
            $table->timestampTz('disputed_at')->nullable();
        });
        Schema::table('hq_billing_accounts', function (Blueprint $table): void {
            $table->date('card_expires_on')->nullable(); // last day of the expiry month
            $table->date('card_expiry_warned_for')->nullable(); // which expiry we already emailed about
        });
    }

    public function down(): void
    {
        Schema::table('hq_invoices', function (Blueprint $table): void {
            $table->dropColumn(['pending_ref', 'refunded_minor', 'disputed_at']);
        });
        Schema::table('hq_billing_accounts', function (Blueprint $table): void {
            $table->dropColumn(['card_expires_on', 'card_expiry_warned_for']);
        });
    }
};
