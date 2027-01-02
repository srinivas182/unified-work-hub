<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Leavers: when someone's last day was over and we told Identity and Payroll
 * (StaffLeft), so it happens once. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_records', function (Blueprint $table): void {
            $table->timestampTz('left_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff_records', function (Blueprint $table): void {
            $table->dropColumn('left_at');
        });
    }
};
