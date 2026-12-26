<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 54B (ADR-0152): reports from people who got an unexpected email from
 * a workspace. Platform data on the control plane; the reporter's email is
 * optional, and the address is kept only as a hash for spotting floods.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_abuse_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id')->nullable()->index();
            $table->string('kind', 20); // phishing, spam, scam, other
            $table->string('details', 2000)->nullable();
            $table->string('reporter_email', 254)->nullable();
            $table->string('ip_hash', 64);
            $table->string('status', 12)->default('new'); // new, handled, dismissed
            $table->foreignUuid('handled_by')->nullable()->constrained('hq_staff');
            $table->timestampTz('handled_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_abuse_reports');
    }
};
