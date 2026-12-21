<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invite links (Sprint 3 competitor review, ADR-0020): one link to share in a
 * team WhatsApp group. People who join wait for an admin's approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invite_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('role', 40);
            $table->foreignUuid('role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->foreignUuid('created_by')->constrained('users');
            $table->string('allowed_domain', 190)->nullable(); // e.g. ekasi.co.za
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('invite_links', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('invite_links');
    }
};
