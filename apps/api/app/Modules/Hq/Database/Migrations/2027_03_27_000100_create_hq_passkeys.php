<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 54A-2 (ADR-0151): passkeys for our own HQ staff, so a fake HQ
 * sign-in page can't catch a code. Public keys only; the private key never
 * leaves the staff member's device.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_passkeys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('hq_staff_id')->constrained('hq_staff')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('credential_id', 1024)->unique(); // base64url
            $table->text('record'); // the library's credential record, JSON
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampsTz();
            $table->index('hq_staff_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_passkeys');
    }
};
