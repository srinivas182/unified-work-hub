<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 20D (ADR-0039): signing in with Google or Microsoft, and finished passkeys.
 *
 * Both are person-owned, not tenant-owned, like passwords: a person signs in to
 * any workspace they belong to. Membership is still checked on every sign-in.
 * POPIA: we keep only the provider's account id and the email it reported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider', 20); // google | microsoft
            $table->string('subject', 255); // Google "sub"; Microsoft "{tid}:{oid}"
            $table->string('email', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'subject']);
            $table->unique(['user_id', 'provider']);
        });

        // A passkey belongs to the web address it was made on (the WebAuthn relying party).
        Schema::table('passkeys', function (Blueprint $table): void {
            $table->string('rp_id', 255)->nullable()->after('user_id');
            $table->text('record')->nullable(); // the verified credential record (JSON), public data only
        });
    }

    public function down(): void
    {
        Schema::table('passkeys', function (Blueprint $table): void {
            $table->dropColumn(['rp_id', 'record']);
        });
        Schema::dropIfExists('social_accounts');
    }
};
