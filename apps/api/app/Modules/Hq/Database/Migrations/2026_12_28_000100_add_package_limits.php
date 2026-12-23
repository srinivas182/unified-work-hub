<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 29A (ADR-0074): packages carry limits (companies, people) and how long a module trial lasts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hq_packages', function (Blueprint $table): void {
            $table->jsonb('limits')->default('{}');
            $table->unsignedSmallInteger('trial_days')->default(14);
        });
    }

    public function down(): void
    {
        Schema::table('hq_packages', function (Blueprint $table): void {
            $table->dropColumn(['limits', 'trial_days']);
        });
    }
};
