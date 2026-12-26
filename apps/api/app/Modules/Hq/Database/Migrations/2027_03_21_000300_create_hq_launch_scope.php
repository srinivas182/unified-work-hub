<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 50 (ADR-0143): what's in the public launch, module by module and industry by industry,
 * and (Sprint 51) which founding business confirmed each industry fits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_launch_scope', function (Blueprint $table): void {
            $table->string('key', 80)->primary(); // module:assets, pack:it-services
            $table->string('decision', 6)->nullable(); // in, later, out
            $table->string('note', 500)->nullable();
            $table->string('decided_by', 120)->nullable();
            $table->string('fit_confirmed_by', 160)->nullable(); // the founding business, as HQ writes it
            $table->date('fit_confirmed_on')->nullable();
            $table->string('fit_note', 500)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_launch_scope');
    }
};
