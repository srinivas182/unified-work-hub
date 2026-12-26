<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 54C (ADR-0153): each workspace's own data key, stored only wrapped
 * (encrypted) by the platform's key-encryption key, which lives outside the
 * database. A copy of the database alone, or the app key alone, opens nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_keys', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->unsignedInteger('version');
            $table->text('wrapped_key');
            $table->timestampTz('created_at');
            $table->primary(['group_id', 'version']);
        });
        Rls::enable('tenant_keys');
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_keys');
    }
};
