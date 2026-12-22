<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work between companies (Sprint 16, ADR-0031): links between jobs in
 * different companies of a group. "split" joins the jobs made from one
 * request that needed two companies; "work_order" goes from the job that
 * asked to the job doing the work. Rows hold only ids, so they belong to
 * the group; what each side may see of the other is decided in the service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_job_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('kind', 12); // split, work_order
            $table->uuid('from_job_id');
            $table->uuid('from_company_id');
            $table->uuid('to_job_id');
            $table->uuid('to_company_id');
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['from_job_id', 'to_job_id']);
            $table->index('to_job_id');
        });
        Rls::enable('work_job_links');
    }

    public function down(): void
    {
        Rls::disable('work_job_links');
        Schema::dropIfExists('work_job_links');
    }
};
