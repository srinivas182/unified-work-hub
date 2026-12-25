<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 46A (ADR-0131): the partner's referral code a sign-up came with, until the workspace is made. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sign_up_requests', function (Blueprint $table): void {
            $table->string('referral_code', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sign_up_requests', function (Blueprint $table): void {
            $table->dropColumn('referral_code');
        });
    }
};
