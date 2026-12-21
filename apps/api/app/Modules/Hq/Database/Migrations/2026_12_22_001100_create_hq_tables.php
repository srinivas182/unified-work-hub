<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HQ console (ADR-0021), on the control plane. Not tenant data: these tables
 * describe our own staff, our packages and each customer's subscription.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_staff', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('email', 254);
            $table->string('password');
            $table->string('role', 20); // owner, admin, support, finance
            $table->text('two_factor_secret')->nullable(); // encrypted
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->rememberToken();
            $table->timestamp('last_sign_in_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX hq_staff_email_unique ON hq_staff (lower(email))');

        Schema::create('hq_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 60); // e.g. "work-hub"
            $table->unsignedInteger('version')->default(1);
            $table->string('name', 80);
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('draft'); // draft, published, superseded, retired
            $table->jsonb('modules')->default('[]');
            $table->jsonb('features')->default('[]');
            $table->unsignedInteger('price_per_seat_minor'); // e.g. cents
            $table->char('currency', 3)->default('ZAR');
            $table->unsignedInteger('min_seats')->default(1);
            $table->boolean('guests_free')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->unique(['key', 'version']);
        });

        Schema::create('hq_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->unique()->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->foreignUuid('package_id')->constrained('hq_packages');
            $table->unsignedInteger('seats');
            $table->string('status', 20)->default('trial'); // trial, active, cancelled
            $table->date('trial_ends_on')->nullable();
            $table->timestamps();
        });

        Schema::create('hq_feature_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('group_id')->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->string('feature', 60);
            $table->boolean('enabled');
            $table->uuid('set_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'feature']);
        });

        Schema::create('hq_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 60)->unique();
            $table->string('name', 80);
            $table->string('kind', 30); // industry-pack, workflow, form, report
            $table->string('industry', 60)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('draft'); // draft, published, retired
            $table->unsignedInteger('version')->default(1);
            $table->jsonb('requires_modules')->default('[]');
            $table->timestamps();
        });

        Schema::create('hq_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('staff_id')->nullable();
            $table->string('staff_name', 120)->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 40)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->jsonb('changes')->default('{}');
            $table->ipAddress('ip')->nullable();
            $table->string('device', 160)->nullable();
            $table->timestampTz('occurred_at', 3)->useCurrent();
            $table->index('occurred_at');
            $table->index(['subject_type', 'subject_id']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION hq_audit_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
              RAISE EXCEPTION 'hq_audit_events is append-only' USING ERRCODE = 'insufficient_privilege';
            END $$;
            CREATE TRIGGER hq_audit_append_only BEFORE UPDATE OR DELETE ON hq_audit_events
              FOR EACH ROW EXECUTE FUNCTION hq_audit_append_only();
            CREATE TRIGGER hq_audit_no_truncate BEFORE TRUNCATE ON hq_audit_events
              FOR EACH STATEMENT EXECUTE FUNCTION hq_audit_append_only();
            DO $$
            BEGIN
              IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'uwh_app') THEN
                REVOKE UPDATE, DELETE, TRUNCATE ON hq_audit_events FROM uwh_app;
              END IF;
            END $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS hq_audit_events');
        DB::unprepared('DROP FUNCTION IF EXISTS hq_audit_append_only()');
        Schema::dropIfExists('hq_templates');
        Schema::dropIfExists('hq_feature_overrides');
        Schema::dropIfExists('hq_subscriptions');
        Schema::dropIfExists('hq_packages');
        Schema::dropIfExists('hq_staff');
    }
};
