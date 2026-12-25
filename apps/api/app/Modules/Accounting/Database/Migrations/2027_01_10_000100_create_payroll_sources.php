<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 38D (ADR-0108): payroll run elsewhere (SimplePay, or any payroll's
 * journal file) brought into the books. Which SimplePay company is this
 * one, and where each payroll line lands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acc_payroll_sources', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->string('provider', 20)->nullable(); // simplepay
            $table->string('external_client_id', 40)->nullable();
            $table->string('external_client_name', 120)->nullable();
            $table->jsonb('mappings')->default('{}'); // payroll line label => account id
            $table->timestamps();
        });
        Rls::enable('acc_payroll_sources', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_payroll_sources');
    }
};
