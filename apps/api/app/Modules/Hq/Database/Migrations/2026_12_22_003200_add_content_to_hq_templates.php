<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Template studio v1 (Sprint 17, ADR-0032): the content of a template, e.g. an industry pack. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_templates', function (Blueprint $table): void {
            $table->jsonb('content')->nullable();
            $table->timestamp('published_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hq_templates', function (Blueprint $table): void {
            $table->dropColumn(['content', 'published_at']);
        });
    }
};
