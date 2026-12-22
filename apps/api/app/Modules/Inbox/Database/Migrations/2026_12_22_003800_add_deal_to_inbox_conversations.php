<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 21D: a conversation that became a lead remembers its deal (expand only). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->uuid('deal_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dropColumn('deal_id');
        });
    }
};
