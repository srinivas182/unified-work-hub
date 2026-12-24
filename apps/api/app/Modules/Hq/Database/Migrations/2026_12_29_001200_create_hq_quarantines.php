<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Sprint 31C (ADR-0084): quarantining a workspace needs two people; the evidence is kept. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_quarantines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('status', 10); // requested, active, released, cancelled
            $table->text('reason'); // for HQ: why
            $table->text('evidence'); // what we saw: links, ticket numbers, log lines
            $table->text('message'); // what the owners are told
            $table->uuid('requested_by');
            $table->uuid('approved_by')->nullable();
            $table->uuid('released_by')->nullable();
            $table->text('release_note')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'status']);
        });
        // One open request or quarantine per workspace at a time.
        DB::statement("create unique index hq_quarantines_one_open on hq_quarantines (group_id) where status in ('requested', 'active')");
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_quarantines');
    }
};
