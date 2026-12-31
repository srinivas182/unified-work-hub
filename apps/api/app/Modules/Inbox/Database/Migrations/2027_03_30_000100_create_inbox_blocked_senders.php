<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 57G (ADR-0164): blocked senders. Email from a blocked address (or a whole
 * blocked domain, stored as "@domain") to one company's inbox (or the group's, when
 * company_id is empty) is accepted and dropped, without a bounce. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_blocked_senders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->string('address', 254);
            $table->uuid('created_by')->nullable();
            $table->unsignedInteger('times_blocked')->default(0);
            $table->timestampTz('last_blocked_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'company_id', 'address']);
        });
        DB::statement("create unique index inbox_blocked_senders_unique on inbox_blocked_senders (group_id, coalesce(company_id::text, ''), address)");
        Rls::enable('inbox_blocked_senders', companyScoped: true, groupWideRows: true);
    }

    public function down(): void
    {
        Rls::disable('inbox_blocked_senders');
        Schema::dropIfExists('inbox_blocked_senders');
    }
};
