<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 42A (ADR-0118): visits to a site for a job: who goes, when, for how
 * long and where, and what happened when they got there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_visits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->uuid('technician_id')->nullable();
            $table->timestampTz('starts_at')->nullable(); // null: not booked yet
            $table->unsignedSmallInteger('minutes')->default(60);
            $table->string('address', 200)->nullable();
            $table->string('area', 80)->nullable(); // suburb or town, for route order
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 12)->default('planned'); // planned, on_the_way, on_site, done, not_done
            $table->timestampTz('on_way_at')->nullable();
            $table->timestampTz('arrived_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->string('outcome', 500)->nullable();
            $table->uuid('calendar_event_id')->nullable(); // the entry on the technician's calendar
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'starts_at']);
            $table->index(['group_id', 'technician_id', 'starts_at']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('field_visits', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('field_visits');
    }
};
