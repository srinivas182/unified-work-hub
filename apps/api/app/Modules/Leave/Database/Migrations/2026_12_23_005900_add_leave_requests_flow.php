<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 26B (ADR-0064): asking for leave and deciding it. The approval,
 * who covers, the calendar block, an optional note (e.g. a sick note photo),
 * and how many people may be away at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->uuid('approval_request_id')->nullable();
            $table->uuid('cover_user_id')->nullable();
            $table->boolean('hand_over')->default(false);
            $table->uuid('calendar_event_id')->nullable();
            $table->string('note_path', 300)->nullable();
            $table->string('note_name', 200)->nullable();
            $table->string('decision_comment', 500)->nullable();
        });
        Schema::table('leave_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('max_away')->nullable(); // most people in a team away at once; null: no limit
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropColumn(['approval_request_id', 'cover_user_id', 'hand_over', 'calendar_event_id', 'note_path', 'note_name', 'decision_comment']);
        });
        Schema::table('leave_settings', function (Blueprint $table): void {
            $table->dropColumn('max_away');
        });
    }
};
