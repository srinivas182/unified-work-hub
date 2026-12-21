<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Test-only: a shareable record type, standing in for jobs until Sprint 7. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_probes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('label');
            $table->timestamps();
        });
        Rls::enable('guest_probes', companyScoped: true);
        Rls::guestAware('guest_probes');
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_probes');
    }
};
