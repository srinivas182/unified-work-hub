<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 30C (ADR-0079): the same idea from different customers is merged into one; what's new is published from HQ. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_feedback', function (Blueprint $table): void {
            $table->uuid('merged_into')->nullable()->index();
        });
        Schema::create('hq_changelog', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 120);
            $table->text('body');
            $table->date('published_on');
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_changelog');
        Schema::table('hq_feedback', function (Blueprint $table): void {
            $table->dropColumn('merged_into');
        });
    }
};
