<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 46B (ADR-0132): the name to thank in What's new, only when the person chose to be named. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_items', function (Blueprint $table): void {
            $table->string('credit_name', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feedback_items', function (Blueprint $table): void {
            $table->dropColumn('credit_name');
        });
    }
};
