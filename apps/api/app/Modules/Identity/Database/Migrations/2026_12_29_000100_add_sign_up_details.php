<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 29B (ADR-0075): a sign-up can carry a short business description (to build the hub) and an optional cell number. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sign_up_requests', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('phone', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sign_up_requests', function (Blueprint $table): void {
            $table->dropColumn(['description', 'phone']);
        });
    }
};
