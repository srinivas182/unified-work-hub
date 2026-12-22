<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ideas and issues from every workspace, for HQ triage (ADR-0033). No names of who raised them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_feedback', function (Blueprint $table): void {
            $table->uuid('id')->primary(); // the cell's id for the item
            $table->uuid('group_id');
            $table->string('cell', 40);
            $table->string('kind', 6);
            $table->string('title', 140);
            $table->text('details')->nullable();
            $table->string('page', 200)->nullable();
            $table->unsignedInteger('votes')->default(0);
            $table->string('status', 12)->default('new');
            $table->text('reply')->nullable();
            $table->timestamps();
            $table->index(['kind', 'status', 'votes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_feedback');
    }
};
