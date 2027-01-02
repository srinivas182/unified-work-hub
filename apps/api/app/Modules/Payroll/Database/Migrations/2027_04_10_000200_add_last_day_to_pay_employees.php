<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Leavers: someone's last day, from Staff (StaffLeaving), so pay runs for
 * periods after it leave them out. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_employees', function (Blueprint $table): void {
            $table->date('last_day')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pay_employees', function (Blueprint $table): void {
            $table->dropColumn('last_day');
        });
    }
};
