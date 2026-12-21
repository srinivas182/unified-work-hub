<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Control plane database (separate from every cell). No customer business data:
 * which cell hosts which group, its web addresses, and keyed hashes of people's
 * email addresses and cell numbers for "find my workspace".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cp_cells', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 40)->unique(); // e.g. za-1
            $table->string('region', 40);
            $table->string('origin_url', 255);
            $table->text('signing_key'); // encrypted
            $table->string('status', 20)->default('active'); // active, draining, closed
            $table->boolean('accepts_new_groups')->default(true);
            $table->timestamps();
        });

        Schema::create('cp_groups', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->foreignUuid('cell_id')->constrained('cp_cells');
            $table->string('slug', 63)->unique();
            $table->string('status', 20);
            $table->timestamps();
        });

        Schema::create('cp_hosts', function (Blueprint $table): void {
            $table->string('host', 253)->primary();
            $table->foreignUuid('group_id')->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cp_finder_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('identifier_hash', 64);
            $table->foreignUuid('group_id')->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['identifier_hash', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cp_finder_entries');
        Schema::dropIfExists('cp_hosts');
        Schema::dropIfExists('cp_groups');
        Schema::dropIfExists('cp_cells');
    }
};
