<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 46A (ADR-0131): the partner programme. IT resellers (starting with
 * Ekasi) bring customers with a referral code and earn a share of what those
 * customers pay us, before VAT, for their first months. Control plane only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_partners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('code', 16)->unique(); // the referral code in their link
            $table->string('email', 254); // where statements go
            $table->unsignedSmallInteger('commission_percent')->default(20);
            $table->unsignedSmallInteger('commission_months')->default(12);
            $table->string('status', 10)->default('active'); // active, paused
            $table->string('payout_details', 160)->nullable(); // "FNB •••• 4021", never a full account number
            $table->uuid('created_by')->nullable();
            $table->timestampsTz();
        });

        Schema::create('hq_partner_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('hq_partners')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email', 254)->unique();
            $table->char('link_hash', 64)->nullable(); // one-time sign-in link
            $table->timestampTz('link_expires_at')->nullable();
            $table->timestampTz('last_sign_in_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
        });

        Schema::create('hq_partner_referrals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('hq_partners')->cascadeOnDelete();
            $table->string('customer_name', 160);
            $table->string('customer_email', 254)->nullable(); // only when the partner invited them
            $table->string('invite_code', 16)->nullable()->unique(); // partner code + a short tag, so the sign-up matches this invitation
            $table->uuid('group_id')->nullable()->unique(); // set when the workspace appears
            $table->timestampTz('invited_at')->nullable();
            $table->timestampTz('signed_up_at')->nullable();
            $table->timestampTz('first_paid_at')->nullable();
            $table->uuid('invited_by')->nullable();
            $table->timestampsTz();
            $table->index(['partner_id', 'created_at']);
        });

        Schema::create('hq_partner_ledger', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('partner_id')->constrained('hq_partners')->cascadeOnDelete();
            $table->uuid('group_id')->nullable();
            $table->uuid('invoice_id')->nullable()->unique(); // a paid invoice earns once
            $table->string('kind', 12); // commission, payout, adjustment
            $table->bigInteger('amount_minor'); // cents; payouts negative
            $table->string('note', 200)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampsTz();
            $table->index(['partner_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_partner_ledger');
        Schema::dropIfExists('hq_partner_referrals');
        Schema::dropIfExists('hq_partner_users');
        Schema::dropIfExists('hq_partners');
    }
};
