<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 53I (ADR-0149): a cancelled workspace's data is deleted 90 days on,
 * after two emails. Additive only. Workspaces cancelled before this change
 * count from the day it ships, so nobody is deleted without the full notice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_subscriptions', function (Blueprint $table): void {
            $table->date('cancelled_on')->nullable();
            $table->date('deletion_warned_on')->nullable();
            $table->date('deletion_final_on')->nullable();
            $table->timestampTz('data_deleted_at')->nullable();
            $table->index(['status', 'cancelled_on']);
        });
        DB::table('hq_subscriptions')->where('status', 'cancelled')->whereNull('cancelled_on')->update(['cancelled_on' => now('Africa/Johannesburg')->toDateString()]);
    }

    public function down(): void
    {
        Schema::table('hq_subscriptions', function (Blueprint $table): void {
            $table->dropIndex(['status', 'cancelled_on']);
            $table->dropColumn(['cancelled_on', 'deletion_warned_on', 'deletion_final_on', 'data_deleted_at']);
        });
    }
};
