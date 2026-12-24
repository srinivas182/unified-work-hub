<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 38A (ADR-0105): what was declared to SARS each month (EMP201), with
 * the payment reference SARS gave, so the next month and the EMP501 can be
 * checked against it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_submissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('kind', 10); // emp201
            $table->string('period', 7); // 2027-01
            $table->bigInteger('paye_minor');
            $table->bigInteger('sdl_minor');
            $table->bigInteger('uif_minor');
            $table->bigInteger('total_minor');
            $table->string('prn', 19)->nullable();
            $table->uuid('submitted_by')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'kind', 'period']);
        });
        Rls::enable('pay_submissions', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_submissions');
    }
};
