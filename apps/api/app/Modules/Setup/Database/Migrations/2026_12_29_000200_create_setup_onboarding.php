<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 29B (ADR-0075): what a new workspace told us at sign-up, and which getting-started tips went out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_onboarding', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->text('description')->nullable();
            // The owner's cell number, only for tips; cleared when the trial ends.
            $table->string('phone', 20)->nullable();
            $table->string('method', 12);
            $table->timestampTz('signed_up_at');
            $table->jsonb('nudges')->default('{}');
            $table->boolean('tips_off')->default(false);
            $table->timestampsTz();
        });
        Rls::enable('setup_onboarding');

        // Read by the daily tips command before any workspace context exists (no personal data).
        Schema::create('setup_nudge_due', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_nudge_due');
        Schema::dropIfExists('setup_onboarding');
    }
};
