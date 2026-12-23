<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 25A (ADR-0058): the service desk. A ticket is a job of the company's
 * "Support ticket" type, so it gets time targets, comments, files and the
 * board; this table keeps what only tickets have: who asked and how.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('desk_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('ticket_type_id');
            $table->uuid('enabled_by');
            $table->timestamps();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('desk_settings', companyScoped: true);

        Schema::create('desk_tickets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('job_id');
            $table->string('channel', 12); // phone, email, portal, whatsapp, staff
            $table->string('requester_name', 120)->nullable();
            $table->string('requester_email', 200)->nullable();
            $table->string('requester_phone', 30)->nullable();
            $table->uuid('work_job_id')->nullable(); // the job the ticket became
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'job_id']);
            $table->index(['group_id', 'work_job_id']);
        });
        Rls::enable('desk_tickets', companyScoped: true);
    }

    public function down(): void
    {
        Schema::dropIfExists('desk_tickets');
        Schema::dropIfExists('desk_settings');
    }
};
