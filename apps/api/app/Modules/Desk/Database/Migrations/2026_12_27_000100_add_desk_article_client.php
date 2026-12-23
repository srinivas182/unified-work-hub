<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 28C: a help article can be just for one client (their Wi-Fi, their printer); others see only general articles. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('desk_articles', function (Blueprint $table): void {
            $table->uuid('client_id')->nullable();
            $table->index(['group_id', 'company_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::table('desk_articles', function (Blueprint $table): void {
            $table->dropColumn('client_id');
        });
    }
};
