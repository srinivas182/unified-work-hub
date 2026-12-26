<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 49B (ADR-0142): the pilot's customers and their weekly check-ins, in HQ.
 * Notes about how the pilot goes, never the customer's business data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_pilots', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->date('started_on');
            $table->string('contact', 120)->nullable(); // who HQ talks to, as HQ writes it
            $table->string('added_by', 120);
            $table->timestampsTz();
        });
        Schema::create('hq_checkins', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->date('held_on');
            $table->string('health', 6); // green, amber, red
            $table->text('notes')->nullable();
            $table->jsonb('actions')->default('[]'); // [{text, who, due, done}]
            $table->string('recorded_by', 120);
            $table->timestampsTz();
            $table->index(['group_id', 'held_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_checkins');
        Schema::dropIfExists('hq_pilots');
    }
};
