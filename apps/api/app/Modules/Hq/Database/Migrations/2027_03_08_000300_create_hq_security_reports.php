<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 46B (ADR-0132): the security bug bounty. Researchers report from
 * the public security page; HQ triages, fixes, pays and (if they agree)
 * thanks them by name on the hall of thanks. Control plane only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_security_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 12)->unique(); // SEC-7K2Q9 for emails
            $table->string('reporter_name', 120);
            $table->string('reporter_email', 254);
            $table->string('title', 160);
            $table->text('details');
            $table->string('affected', 300)->nullable(); // where: a page, an address, an API call
            $table->string('status', 12)->default('new'); // new, triaging, valid, invalid, duplicate, fixed
            $table->string('severity', 10)->nullable(); // low, medium, high, critical
            $table->bigInteger('reward_minor')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->string('credit_name', 120)->nullable(); // on the hall of thanks, only if they agreed
            $table->text('note')->nullable(); // our last message to them
            $table->uuid('handled_by')->nullable();
            $table->timestampTz('fixed_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_security_reports');
    }
};
