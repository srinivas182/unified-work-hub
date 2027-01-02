<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * R2 (ADR-0168): AI credits. One row per workspace: this month's credits used
 * (the package's allowance starts again each month) and bought credits left
 * (they don't expire). Each bought pack is added once, by its HQ invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_ai_credits', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->char('month', 7); // 2027-01
            $table->unsignedInteger('used')->default(0);
            $table->unsignedInteger('bought')->default(0);
            $table->timestamps();
        });
        Rls::enable('organisation_ai_credits');

        Schema::create('organisation_ai_credit_topups', function (Blueprint $table): void {
            $table->string('reference', 80)->primary();
            $table->uuid('group_id')->index();
            $table->unsignedInteger('credits');
            $table->timestamps();
        });
        Rls::enable('organisation_ai_credit_topups');
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_ai_credit_topups');
        Schema::dropIfExists('organisation_ai_credits');
    }
};
