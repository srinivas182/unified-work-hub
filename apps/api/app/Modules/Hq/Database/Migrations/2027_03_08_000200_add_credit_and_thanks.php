<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 46B (ADR-0132): who to thank by name (only when they chose it), and
 * which ideas and issues a What's new entry ships, so it thanks them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_feedback', function (Blueprint $table): void {
            $table->string('credit', 120)->nullable();
        });
        Schema::table('hq_changelog', function (Blueprint $table): void {
            $table->jsonb('feedback_ids')->default('[]');
            $table->jsonb('thanks')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('hq_changelog', function (Blueprint $table): void {
            $table->dropColumn(['feedback_ids', 'thanks']);
        });
        Schema::table('hq_feedback', function (Blueprint $table): void {
            $table->dropColumn('credit');
        });
    }
};
