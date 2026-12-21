<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only tenant-owned table used to prove the isolation layers work.
 * Built exactly as every real tenant table must be.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenancy_probes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id')->index();
            $table->uuid('company_id')->index();
            $table->string('label');
            $table->timestamps();
        });

        Rls::enable('tenancy_probes', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('tenancy_probes');
    }
};
