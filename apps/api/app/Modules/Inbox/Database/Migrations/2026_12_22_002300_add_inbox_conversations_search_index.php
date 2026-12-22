<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Search (Sprint 12, ADR-0027): a trigram index so "contains" searches on
 * inbox_conversations.subject stay fast as a workspace grows. pg_trgm is a trusted extension.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX IF NOT EXISTS inbox_conversations_subject_trgm ON inbox_conversations USING gin (subject gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS inbox_conversations_subject_trgm');
    }
};
