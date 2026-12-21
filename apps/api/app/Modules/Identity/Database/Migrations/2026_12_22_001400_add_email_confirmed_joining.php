<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invite links limited to a company email domain can let people in once
 * they confirm they own an address there (Sprint 8). Expand only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invite_links', function (Blueprint $table): void {
            $table->boolean('auto_approve')->default(false);
        });

        Schema::create('join_confirmations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('invite_link_id')->constrained('invite_links')->cascadeOnDelete();
            $table->string('email', 254);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('join_confirmations', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('join_confirmations');
        Schema::table('invite_links', function (Blueprint $table): void {
            $table->dropColumn('auto_approve');
        });
    }
};
