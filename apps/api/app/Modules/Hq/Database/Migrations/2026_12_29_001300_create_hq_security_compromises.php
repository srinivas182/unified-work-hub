<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 31D (ADR-0085): the security-compromise log. Every suspected breach
 * is written down with what we did and when: tell affected customers at once
 * (we are their operator, POPIA s21), tell the Regulator on its eServices
 * portal when the data is ours (s22), contain, close with a note. Rows are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_security_compromises', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 160);
            $table->string('status', 10); // open, contained, closed
            $table->timestamp('found_at');
            $table->text('what_happened');
            $table->string('data_kinds', 1000);
            $table->jsonb('group_ids'); // affected workspaces
            $table->boolean('ours')->default(false); // our own customers' account or billing data: we report it ourselves
            $table->unsignedInteger('people_estimate')->nullable();
            $table->text('what_to_do')->nullable(); // advice to customers
            $table->timestamp('customers_told_at')->nullable();
            $table->unsignedInteger('customers_told')->default(0);
            $table->string('regulator_ref', 120)->nullable();
            $table->timestamp('regulator_told_at')->nullable();
            $table->text('regulator_note')->nullable(); // when not needed, why
            $table->timestamp('contained_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('close_note')->nullable();
            $table->uuid('recorded_by');
            $table->timestamps();
            $table->index(['status', 'found_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_security_compromises');
    }
};
