<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 38B (ADR-0106): what SARS needs on the EMP501 and IRP5 that the
 * payroll didn't hold yet: the employer's contact, SIC7 code and address,
 * and each person's home address. Expand-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_settings', function (Blueprint $table): void {
            $table->string('contact_name', 100)->nullable();
            $table->string('contact_phone', 15)->nullable();
            $table->string('contact_email', 70)->nullable();
            $table->string('sic7', 5)->nullable();
            $table->string('street', 26)->nullable();
            $table->string('suburb', 33)->nullable();
            $table->string('city', 21)->nullable();
            $table->string('postal_code', 4)->nullable();
        });
        Schema::table('pay_employees', function (Blueprint $table): void {
            $table->text('home_street')->nullable(); // encrypted
            $table->string('home_suburb', 33)->nullable();
            $table->string('home_city', 21)->nullable();
            $table->string('home_postal_code', 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pay_employees', fn (Blueprint $t) => $t->dropColumn(['home_street', 'home_suburb', 'home_city', 'home_postal_code']));
        Schema::table('pay_settings', fn (Blueprint $t) => $t->dropColumn(['contact_name', 'contact_phone', 'contact_email', 'sic7', 'street', 'suburb', 'city', 'postal_code']));
    }
};
