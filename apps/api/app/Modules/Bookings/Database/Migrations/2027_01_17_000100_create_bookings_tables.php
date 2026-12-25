<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 43A (ADR-0121): online bookings. A company's booking page (hours,
 * notice, how far ahead), what can be booked, the bookings, and a no-RLS
 * table of reminders the hourly run picks up (ids and times only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->unique();
            $table->boolean('enabled')->default(false);
            $table->jsonb('hours')->default('{}'); // ISO weekday => [["08:00","17:00"], …]
            $table->unsignedSmallInteger('notice_hours')->default(2);
            $table->unsignedSmallInteger('days_ahead')->default(30);
            $table->boolean('choose_staff')->default(false);
            $table->boolean('phone_required')->default(true);
            $table->string('intro', 500)->nullable();
            $table->timestamps();
        });
        Rls::enable('booking_pages', companyScoped: true);

        Schema::create('booking_services', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->unsignedSmallInteger('minutes')->default(60);
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->bigInteger('price_minor')->nullable();
            $table->string('place', 10)->default('ours'); // ours: at our place; theirs: we come to them
            $table->jsonb('staff_ids')->default('[]'); // empty: anyone who can be given work
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('booking_services', companyScoped: true);

        Schema::create('bookings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->uuid('service_id');
            $table->string('service_name', 80);
            $table->uuid('staff_id');
            $table->timestampTz('starts_at');
            $table->unsignedSmallInteger('minutes');
            $table->uuid('client_id')->nullable();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address', 200)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('booked'); // booked, cancelled
            $table->string('cancelled_by', 10)->nullable(); // client, staff
            $table->string('token_hash', 64)->unique();
            $table->uuid('job_id')->nullable();
            $table->uuid('calendar_event_id')->nullable();
            $table->string('via', 10)->default('online'); // online, staff
            $table->timestampTz('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'starts_at']);
            $table->index(['group_id', 'staff_id', 'starts_at']);
        });
        Rls::enable('bookings', companyScoped: true);

        Schema::create('bookings_due', function (Blueprint $table): void {
            $table->uuid('item_id')->primary(); // the booking
            $table->uuid('group_id');
            $table->timestampTz('remind_at');
            $table->index('remind_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings_due');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_services');
        Schema::dropIfExists('booking_pages');
    }
};
