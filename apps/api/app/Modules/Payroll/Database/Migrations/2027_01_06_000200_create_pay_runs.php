<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 37C (ADR-0104): pay runs and their payslips. A run is worked out
 * and changed while it's a draft; finalising locks every payslip in it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('frequency', 12);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('pay_date');
            $table->string('label', 60); // "January 2027", "Week ending 22 January 2027"
            $table->string('status', 12); // draft, finalised
            $table->unsignedInteger('number')->nullable(); // per company, when finalised
            $table->bigInteger('gross_minor')->default(0);
            $table->bigInteger('paye_minor')->default(0);
            $table->bigInteger('uif_minor')->default(0); // employee and employer
            $table->bigInteger('sdl_minor')->default(0);
            $table->bigInteger('deductions_minor')->default(0);
            $table->bigInteger('employer_minor')->default(0);
            $table->bigInteger('net_minor')->default(0);
            $table->uuid('created_by')->nullable();
            $table->uuid('finalised_by')->nullable();
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'frequency', 'period_end']);
        });
        Rls::enable('pay_runs', companyScoped: true);

        Schema::create('pay_run_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('run_id');
            $table->uuid('employee_id');
            $table->string('employee_number', 20);
            $table->string('name', 200);
            $table->jsonb('inputs'); // hours, overtime, once-off amounts
            $table->jsonb('payslip'); // the calculation
            $table->bigInteger('gross_minor');
            $table->bigInteger('net_minor');
            $table->timestamps();
            $table->unique(['run_id', 'employee_id']);
            $table->foreign('run_id')->references('id')->on('pay_runs')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('pay_employees');
        });
        Rls::enable('pay_run_lines', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_run_lines');
        Schema::dropIfExists('pay_runs');
    }
};
