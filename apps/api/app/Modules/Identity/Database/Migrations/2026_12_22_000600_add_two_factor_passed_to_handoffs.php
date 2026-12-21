<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Handoffs created when switching companies come from a session that has
 * already passed two-step sign-in, so the person isn't asked again (ADR-0018).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sign_in_handoffs', function (Blueprint $table): void {
            $table->boolean('two_factor_passed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('sign_in_handoffs', function (Blueprint $table): void {
            $table->dropColumn('two_factor_passed');
        });
    }
};
