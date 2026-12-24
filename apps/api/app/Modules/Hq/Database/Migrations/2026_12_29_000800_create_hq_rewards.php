<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 30D (ADR-0080): rewards for accepted ideas and confirmed bugs, as a
 * ledger: earned rows are positive, rows taken off an invoice are negative.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_rewards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('kind', 10); // idea, bug, goodwill, applied, returned
            $table->bigInteger('amount_minor'); // before VAT; negative when used
            $table->uuid('feedback_id')->nullable();
            $table->uuid('invoice_id')->nullable();
            $table->string('note', 200)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'created_at']);
        });
        // One reward per idea or issue, however often its status changes.
        DB::statement("create unique index hq_rewards_once on hq_rewards (feedback_id) where kind in ('idea', 'bug')");
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_rewards');
    }
};
