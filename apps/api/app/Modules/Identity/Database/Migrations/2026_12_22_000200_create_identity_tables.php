<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Identity lives in each cell (ADR-0013).
 *
 * Tenant-owned (row-level security): memberships, identity_group_policies,
 * invitations.
 * Person-owned, not tenant-owned (only the Identity module touches them):
 * users, password_reset_tokens, personal_access_tokens, refresh_tokens,
 * known_devices, sign_in_handoffs, sign_up_requests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('email', 254)->nullable();
            $table->string('phone', 20)->nullable(); // E.164
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->text('two_factor_secret')->nullable(); // encrypted
            $table->json('two_factor_recovery_codes')->nullable(); // hashes only
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable(); // blocks code reuse
            $table->string('locale', 10)->default('en-ZA');
            $table->rememberToken();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (lower(email)) WHERE email IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX users_phone_unique ON users (phone) WHERE phone IS NOT NULL');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_or_phone CHECK (email IS NOT NULL OR phone IS NOT NULL)');

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = group-level role
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 40);
            $table->string('status', 20)->default('active');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'user_id']);
        });
        DB::statement('CREATE UNIQUE INDEX memberships_unique ON memberships (group_id, company_id, user_id) NULLS NOT DISTINCT');
        Rls::enable('memberships');

        Schema::create('identity_group_policies', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->boolean('require_two_factor')->default(false);
            $table->timestamps();
        });
        Rls::enable('identity_group_policies');

        Schema::create('invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('invited_by')->constrained('users');
            $table->string('email', 254)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('role', 40);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUuid('accepted_by')->nullable()->constrained('users');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('invitations', companyScoped: true);

        Schema::create('refresh_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('group_id');
            $table->uuid('family_id')->index();
            $table->string('token_hash', 64)->unique();
            $table->unsignedBigInteger('access_token_id')->nullable();
            $table->string('device_name', 100);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('known_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('device_hash', 64);
            $table->string('label', 120);
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['user_id', 'device_hash']);
        });

        Schema::create('sign_in_handoffs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('group_id');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sign_up_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email', 254)->index();
            $table->string('name', 120);
            $table->string('company_name', 120);
            $table->string('password_hash');
            $table->string('token_hash', 64)->unique();
            $table->string('code_hash', 64);
            $table->unsignedSmallInteger('code_attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sign_up_requests', 'sign_in_handoffs', 'known_devices', 'refresh_tokens', 'invitations',
            'identity_group_policies', 'memberships', 'personal_access_tokens', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
