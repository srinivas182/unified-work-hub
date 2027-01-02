<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * R2 (ADR-0168): every use of AI credits, so the group, each company, each
 * department and each person can see who used how many and for what. No
 * words from the request are kept, only what it was for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisation_ai_usage', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->string('department', 80)->nullable();
            $table->string('purpose', 30);
            $table->unsignedSmallInteger('credits')->default(1);
            $table->timestampTz('created_at');
            $table->index(['group_id', 'created_at']);
            $table->index(['group_id', 'user_id', 'created_at']);
        });
        Rls::enable('organisation_ai_usage');
    }

    public function down(): void
    {
        Schema::dropIfExists('organisation_ai_usage');
    }
};
