<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 41A (ADR-0115): the company's own equipment and vehicles, their
 * maintenance plans (by date, by kilometres or hours, or both), and what
 * happened to each: services, repairs, inspections, readings and faults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('tag', 20); // A-0001, printed on the asset's label
            $table->string('name', 160);
            $table->string('kind', 12)->default('equipment'); // equipment, vehicle, tool, it
            $table->string('category', 60)->nullable();
            $table->string('make', 60)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('serial', 80)->nullable();
            $table->string('location', 120)->nullable();
            $table->uuid('holder_id')->nullable(); // who has it
            $table->string('status', 12)->default('in_use'); // in_use, in_repair, spare, retired
            $table->date('bought_on')->nullable();
            $table->bigInteger('cost_minor')->nullable();
            $table->date('warranty_until')->nullable();
            $table->string('meter_unit', 6)->nullable(); // km, hours
            $table->bigInteger('meter_reading')->nullable();
            $table->timestampTz('meter_read_at')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'tag']);
            $table->index(['company_id', 'kind', 'status']);
        });
        Rls::enable('assets', companyScoped: true);

        Schema::create('asset_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('name', 80); // Service, Safety inspection, Filter change
            $table->unsignedSmallInteger('every_months')->nullable();
            $table->bigInteger('every_meter')->nullable(); // every 15 000 km, every 250 hours
            $table->date('last_done_on')->nullable();
            $table->bigInteger('last_done_meter')->nullable();
            $table->date('next_due_on')->nullable();
            $table->bigInteger('next_due_meter')->nullable();
            $table->unsignedSmallInteger('lead_days')->default(14); // make the job this long before
            $table->bigInteger('lead_meter')->nullable(); // or this many km or hours before
            $table->boolean('make_job')->default(true);
            $table->uuid('owner_id')->nullable(); // the job's owner
            $table->text('checklist')->nullable(); // one step per line, into the job's description
            $table->uuid('job_id')->nullable(); // the open job for this round
            $table->string('made_for', 40)->nullable(); // which round the job was made for, so it's made once
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'next_due_on']);
            $table->index(['job_id']);
        });
        Rls::enable('asset_plans', companyScoped: true);

        Schema::create('asset_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('kind', 12); // service, repair, inspection, reading, fault, job_made, status, assigned, note
            $table->date('happened_on');
            $table->bigInteger('meter')->nullable();
            $table->bigInteger('cost_minor')->nullable();
            $table->uuid('plan_id')->nullable();
            $table->uuid('job_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->uuid('by_user')->nullable();
            $table->timestampTz('created_at');
            $table->index(['company_id', 'asset_id', 'happened_on']);
        });
        Rls::enable('asset_events', companyScoped: true);
        DB::statement('ALTER TABLE asset_events ADD COLUMN seq bigserial');

        // Which workspaces have maintenance due (ids and dates only, read before a workspace is chosen).
        Schema::create('assets_due', function (Blueprint $table): void {
            $table->uuid('item_id')->primary();
            $table->uuid('group_id');
            $table->date('remind_on')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets_due');
        Schema::dropIfExists('asset_events');
        Schema::dropIfExists('asset_plans');
        Schema::dropIfExists('assets');
    }
};
