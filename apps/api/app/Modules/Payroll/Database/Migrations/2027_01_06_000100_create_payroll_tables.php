<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 37A (ADR-0102): payroll foundations. A company's payroll settings,
 * its earnings and deductions, each employee's pay details (sensitive fields
 * encrypted) and their regular earnings and deductions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->unsignedTinyInteger('pay_day')->default(25); // day of the month salaries are paid
            $table->string('paye_reference', 10)->nullable(); // 7xxxxxxxxx
            $table->string('uif_reference', 10)->nullable(); // Uxxxxxxxxx
            $table->string('sdl_reference', 10)->nullable(); // Lxxxxxxxxx
            $table->string('sdl', 10)->default('auto'); // auto (payroll over R500 000 a year), yes, no
            $table->timestamps();
        });
        Rls::enable('pay_settings', companyScoped: true);

        Schema::create('pay_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('key', 40); // basic, overtime, travel_allowance, ... or custom-xxxx
            $table->string('kind', 20); // earning, deduction, employer
            $table->string('name', 80);
            $table->string('sars_code', 4)->nullable(); // IRP5 source code, e.g. 3601
            $table->unsignedSmallInteger('taxable_bp')->default(10000); // share counted for PAYE (travel allowance 8000 = 80%)
            $table->boolean('uif')->default(true); // counts for UIF
            $table->boolean('reduces_tax')->default(false); // a deduction that lowers taxable income (pension, retirement annuity)
            $table->string('calc', 20)->default('fixed'); // fixed amount, percent of basic
            $table->boolean('system')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });
        Rls::enable('pay_items', companyScoped: true);

        Schema::create('pay_employees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('staff_record_id')->unique();
            $table->string('employee_number', 20);
            $table->string('basis', 10); // salary, hourly
            $table->string('frequency', 12)->default('monthly'); // monthly, fortnightly, weekly
            $table->bigInteger('salary_minor')->nullable(); // per month, for salary
            $table->bigInteger('hourly_rate_minor')->nullable(); // for hourly
            $table->unsignedSmallInteger('hours_per_week')->default(45);
            $table->text('tax_number')->nullable(); // encrypted
            $table->text('id_number')->nullable(); // encrypted
            $table->string('id_last4', 4)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->unsignedTinyInteger('medical_members')->default(0); // the employee and dependants on a medical scheme, for the tax credit
            $table->string('bank', 40)->nullable();
            $table->text('bank_account')->nullable(); // encrypted
            $table->string('bank_last4', 4)->nullable();
            $table->string('bank_branch', 10)->nullable();
            $table->string('bank_account_type', 12)->nullable(); // cheque, savings, transmission
            $table->string('status', 10)->default('active'); // active, left
            $table->timestamps();
            $table->unique(['company_id', 'employee_number']);
        });
        Rls::enable('pay_employees', companyScoped: true);

        Schema::create('pay_employee_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('employee_id');
            $table->uuid('item_id');
            $table->bigInteger('amount_minor')->nullable(); // fixed amount per period
            $table->unsignedInteger('percent_bp')->nullable(); // percent of basic, in basis points
            $table->timestamps();
            $table->unique(['employee_id', 'item_id']);
            $table->foreign('employee_id')->references('id')->on('pay_employees')->cascadeOnDelete();
            $table->foreign('item_id')->references('id')->on('pay_items');
        });
        Rls::enable('pay_employee_items', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_employee_items');
        Schema::dropIfExists('pay_employees');
        Schema::dropIfExists('pay_items');
        Schema::dropIfExists('pay_settings');
    }
};
