<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 46A (ADR-0131): the partner referral a workspace arrived with (first touch). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->string('referral_code', 16)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('cp_groups', function (Blueprint $table): void {
            $table->dropColumn('referral_code');
        });
    }
};
