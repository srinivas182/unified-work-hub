<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 54C (ADR-0153): each email attachment's malware check. Additive; older files stay null (from before scanning). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_attachments', function (Blueprint $table): void {
            $table->string('scan_status', 10)->nullable(); // clean, infected, pending
            $table->string('threat', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_attachments', function (Blueprint $table): void {
            $table->dropColumn(['scan_status', 'threat']);
        });
    }
};
