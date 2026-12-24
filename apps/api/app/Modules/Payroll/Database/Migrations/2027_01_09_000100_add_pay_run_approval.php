<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 38C (ADR-0107): approving a pay run before it's final. Expand-only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_runs', function (Blueprint $table): void {
            $table->uuid('approval_request_id')->nullable();
            $table->string('approval_status', 10)->nullable(); // waiting, approved, declined
            $table->timestamp('approval_decided_at')->nullable();
        });
        Schema::table('pay_settings', function (Blueprint $table): void {
            $table->boolean('needs_approval')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('pay_settings', fn (Blueprint $t) => $t->dropColumn('needs_approval'));
        Schema::table('pay_runs', fn (Blueprint $t) => $t->dropColumn(['approval_request_id', 'approval_status', 'approval_decided_at']));
    }
};
