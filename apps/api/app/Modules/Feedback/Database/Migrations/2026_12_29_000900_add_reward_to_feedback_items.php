<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 30D (ADR-0080): the reward HQ gave for this idea or issue, in cents before VAT. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_items', function (Blueprint $table): void {
            $table->integer('reward_minor')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feedback_items', function (Blueprint $table): void {
            $table->dropColumn('reward_minor');
        });
    }
};
