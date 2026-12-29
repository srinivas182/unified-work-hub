<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 55C (ADR-0155): website pages and blog posts built from blocks in HQ; topics for the AI content engine (55D). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_site_topics', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 10); // page | blog
            $table->string('topic', 200);
            $table->string('keyword', 120)->nullable();
            $table->string('audience', 200)->nullable();
            $table->string('status', 12)->default('queued'); // queued | drafted | skipped
            $table->string('source', 10)->default('human'); // human | ai
            $table->timestampsTz();
            $table->index(['status', 'kind', 'created_at']);
        });

        Schema::create('hq_site_pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 10); // page | blog
            $table->string('slug', 80);
            $table->string('title', 120);
            $table->string('description', 200);
            $table->string('keyword', 120)->nullable();
            $table->json('blocks');
            $table->string('status', 12)->default('draft'); // draft | review | published | rejected
            $table->string('source', 10)->default('human'); // human | ai
            $table->foreignUuid('topic_id')->nullable()->constrained('hq_site_topics')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('hq_staff')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('hq_staff')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['kind', 'slug']);
            $table->index(['status', 'kind', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_site_pages');
        Schema::dropIfExists('hq_site_topics');
    }
};
