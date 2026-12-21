<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5 (ADR-0020): custom roles, guest access grants and the two-step
 * grace period. Expand-only: existing memberships keep their system role key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null = usable in every company
            $table->string('name', 60);
            $table->string('description', 200)->nullable();
            $table->string('base', 40); // system role the custom role starts from; sets its level
            $table->jsonb('permissions')->default('[]');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        DB::statement('CREATE UNIQUE INDEX roles_name_unique ON roles (group_id, company_id, lower(name)) NULLS NOT DISTINCT');
        Rls::enable('roles', companyScoped: true, groupWideRows: true);

        Schema::table('memberships', function (Blueprint $table): void {
            $table->foreignUuid('role_id')->nullable()->after('role')->constrained('roles')->restrictOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('invitations', function (Blueprint $table): void {
            $table->foreignUuid('role_id')->nullable()->after('role')->constrained('roles')->restrictOnDelete();
        });

        Schema::create('access_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('resource_type', 40); // e.g. "work.job"
            $table->uuid('resource_id');
            $table->uuid('granted_by')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'resource_type', 'resource_id']);
            $table->index(['group_id', 'company_id', 'user_id']);
        });
        Rls::enable('access_grants', companyScoped: true);

        Schema::table('identity_group_policies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('two_factor_grace_days')->default(7);
            $table->timestamp('two_factor_required_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('identity_group_policies', function (Blueprint $table): void {
            $table->dropColumn(['two_factor_grace_days', 'two_factor_required_at']);
        });
        Rls::disable('access_grants');
        Schema::dropIfExists('access_grants');
        Schema::table('invitations', fn (Blueprint $table) => $table->dropConstrainedForeignId('role_id'));
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('role_id');
        });
        Rls::disable('roles');
        Schema::dropIfExists('roles');
    }
};
