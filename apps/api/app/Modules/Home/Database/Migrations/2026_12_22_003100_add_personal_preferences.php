<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Personal preferences (Sprint 17, ADR-0032): light or dark, language, which guided tours are done. Own-only like the rest of the row. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_preferences', function (Blueprint $table): void {
            $table->string('theme', 6)->default('system'); // system, light, dark
            $table->string('language', 8)->default('en-ZA');
            $table->jsonb('tours_done')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('home_preferences', function (Blueprint $table): void {
            $table->dropColumn(['theme', 'language', 'tours_done']);
        });
    }
};
