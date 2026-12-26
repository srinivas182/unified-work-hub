<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 48B (ADR-0140): how each company works before the pilot (the owner's answers)
 * and what the app measures as it goes, for the pilot results in Sprint 50. Counts only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_baselines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 10); // before (the owner's answers), measured (from the app)
            $table->jsonb('values');
            $table->uuid('taken_by')->nullable();
            $table->timestampTz('taken_at');
            $table->timestampsTz();
            $table->index(['group_id', 'company_id', 'kind', 'taken_at']);
        });
        Rls::enable('setup_baselines', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_baselines');
    }
};
