<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 56B (ADR-0159): providers' own payment ids (Stripe Checkout Sessions, PayPal
 * orders, Yoco checkouts) can be longer than 64 characters, and account-wide webhooks
 * find the attempt by them. Widening only (backward compatible).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_payment_attempts', function (Blueprint $table): void {
            $table->string('provider_reference', 255)->nullable()->change();
            $table->index(['provider', 'provider_reference']);
        });
        Schema::table('billing_payments', function (Blueprint $table): void {
            $table->string('reference', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('billing_payment_attempts', function (Blueprint $table): void {
            $table->dropIndex(['provider', 'provider_reference']);
        });
    }
};
