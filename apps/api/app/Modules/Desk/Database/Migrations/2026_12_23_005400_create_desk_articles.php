<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 25C (ADR-0060): help articles. The AI drafts one from a fixed ticket
 * (with personal details taken out first); a person checks and publishes it.
 * Published articles show on the help page before clients ask.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desk_articles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('status', 10)->default('draft'); // draft, published, archived
            $table->string('title', 200);
            $table->string('summary', 300)->nullable();
            $table->text('body');
            $table->jsonb('ticket_ids')->default('[]');
            $table->boolean('drafted_by_ai')->default(false);
            $table->uuid('created_by')->nullable();
            $table->uuid('published_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('helpful_yes')->default(0);
            $table->unsignedInteger('helpful_no')->default(0);
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'status']);
        });
        Rls::enable('desk_articles', companyScoped: true);
        DB::statement("CREATE INDEX desk_articles_search ON desk_articles USING gin (to_tsvector('english', title || ' ' || coalesce(summary, '') || ' ' || body))");
    }

    public function down(): void
    {
        Schema::dropIfExists('desk_articles');
    }
};
