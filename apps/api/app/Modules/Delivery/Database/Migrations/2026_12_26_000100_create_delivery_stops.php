<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 28B (ADR-0071): collections and deliveries on jobs, given to drivers
 * on a dispatch board, done with proof (photo, signature, one-time code).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_stops', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->string('kind', 8); // collect, deliver
            $table->string('address', 240);
            $table->string('place', 120)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->timestamp('window_from')->nullable();
            $table->timestamp('window_to')->nullable();
            $table->date('run_date');
            $table->uuid('driver_id')->nullable();
            $table->unsignedInteger('sequence')->default(0);
            $table->string('status', 8)->default('pending'); // pending, arrived, done, failed
            $table->string('code', 4)->nullable();
            $table->jsonb('photos')->default('[]');
            $table->text('signature')->nullable(); // SVG path data, digits and M/L only
            $table->string('signed_by', 120)->nullable();
            $table->boolean('code_ok')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('failed_reason', 300)->nullable();
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->uuid('client_ref')->nullable(); // the phone's own id, so an offline resend counts once
            $table->uuid('created_by');
            $table->timestamps();
            $table->unique(['group_id', 'client_ref']);
            $table->index(['group_id', 'company_id', 'run_date']);
            $table->index(['group_id', 'driver_id', 'run_date']);
            $table->index(['group_id', 'job_id']);
        });
        Rls::enable('delivery_stops', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_stops');
    }
};
