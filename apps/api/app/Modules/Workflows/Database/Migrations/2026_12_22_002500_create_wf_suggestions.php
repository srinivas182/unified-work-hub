<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Staff suggestions for workflow changes (Sprint 14, ADR-0029): an admin accepts one into the draft or declines it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wf_suggestions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('workflow_id')->constrained('wf_workflows')->cascadeOnDelete();
            $table->jsonb('definition');
            $table->string('note', 1000);
            $table->uuid('suggested_by');
            $table->string('status', 10)->default('open'); // open, accepted, declined
            $table->uuid('decided_by')->nullable();
            $table->string('reply', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['workflow_id', 'status']);
        });
        Rls::enable('wf_suggestions', companyScoped: true, groupWideRows: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('wf_suggestions');
    }
};
