<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 22D (ADR-0049): payments (online and recorded by hand), the
 * client's invoice links, payment attempts, and polite reminders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_settings', function (Blueprint $table): void {
            $table->boolean('reminders_on')->default(true);
            $table->jsonb('reminder_days')->default('[-3, 0, 7, 14]'); // days from the due date; negative is before
        });

        Schema::create('billing_invoice_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('channel', 10); // email, whatsapp, link, reminder
            $table->string('recipient', 160)->nullable();
            $table->uuid('created_by')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestampTz('last_viewed_at')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->index('invoice_id');
        });
        Rls::enable('billing_invoice_links', companyScoped: true);

        Schema::create('billing_payment_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->string('provider', 12);
            $table->string('reference', 64)->unique();
            $table->bigInteger('amount_minor');
            $table->string('status', 10)->default('pending'); // pending, paid, failed
            $table->string('provider_reference', 64)->nullable();
            $table->string('payer_email', 160)->nullable();
            $table->timestamps();
        });
        Rls::enable('billing_payment_attempts', companyScoped: true);

        Schema::create('billing_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->bigInteger('amount_minor');
            $table->string('method', 12); // paystack, payfast, eft, cash, card, other
            $table->string('reference', 120)->nullable();
            $table->date('received_on');
            $table->uuid('attempt_id')->nullable()->unique();
            $table->uuid('recorded_by')->nullable();
            $table->string('note', 300)->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->index(['invoice_id']);
        });
        Rls::enable('billing_payments', companyScoped: true);

        Schema::create('billing_reminders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->smallInteger('step')->nullable(); // day offset from the due date; null when sent by hand
            $table->string('channel', 10); // whatsapp, email
            $table->uuid('sent_by')->nullable();
            $table->timestampTz('sent_at');
            $table->index(['invoice_id', 'sent_at']);
        });
        Rls::enable('billing_reminders', companyScoped: true);

        // When an invoice's next reminder is due: ids and times only, no row-level security.
        Schema::create('billing_reminders_due', function (Blueprint $table): void {
            $table->uuid('invoice_id')->primary();
            $table->uuid('group_id');
            $table->timestampTz('remind_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_reminders_due');
        foreach (['billing_reminders', 'billing_payments', 'billing_payment_attempts', 'billing_invoice_links'] as $t) {
            Rls::disable($t);
            Schema::dropIfExists($t);
        }
        Schema::table('billing_settings', fn (Blueprint $table) => $table->dropColumn(['reminders_on', 'reminder_days']));
    }
};
