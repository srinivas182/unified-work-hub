<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 54D (ADR-0154): security alerts from every cell and the control plane, for HQ to review. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_security_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('cell', 40);
            $table->uuid('group_id')->nullable()->index();
            $table->string('kind', 60);
            $table->string('severity', 10);
            $table->string('summary', 300);
            $table->json('context');
            $table->foreignUuid('acknowledged_by')->nullable()->constrained('hq_staff');
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['acknowledged_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_security_alerts');
    }
};
