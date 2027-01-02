<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Money safety for invoice payment links (R1, ADR-0167): a payment the provider
 * never told us about is checked again (billing_payment_checks: an index of
 * workspaces with checks due, like billing_reminders_due, holding no personal
 * data), and a company can let clients pay part of an invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_payment_checks', function (Blueprint $table): void {
            $table->uuid('attempt_id')->primary();
            $table->uuid('group_id');
            $table->timestampTz('check_at')->index();
            $table->unsignedSmallInteger('tries')->default(0);
        });
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->boolean('part_payments_on')->default(false);
            $table->bigInteger('part_payment_min_minor')->default(5000);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_payment_checks');
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->dropColumn(['part_payments_on', 'part_payment_min_minor']);
        });
    }
};
