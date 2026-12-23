<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 26-0: a checklist task can be for "the person it's about" (a new
 * starter, a leaver). Until they have an account it sits with the job's owner,
 * marked, and moves to them when they join.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_job_tasks', function (Blueprint $table): void {
            $table->boolean('for_subject')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('work_job_tasks', function (Blueprint $table): void {
            $table->dropColumn('for_subject');
        });
    }
};
