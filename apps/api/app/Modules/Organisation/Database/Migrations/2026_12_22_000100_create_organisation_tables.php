<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The tenant. Protected by its own id: a request only ever sees its own group.
        Schema::create('groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('slug', 63)->unique();
            $table->string('status', 20)->default('trial');
            $table->string('cell', 40);
            $table->char('country_code', 2)->default('ZA');
            $table->string('timezone', 64)->default('Africa/Johannesburg');
            $table->string('default_locale', 10)->default('en-ZA');
            $table->timestamps();
        });
        Rls::enable('groups', groupColumn: 'id');

        Schema::create('companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->constrained('groups')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('legal_name', 200)->nullable();
            $table->timestamps();
            $table->index(['group_id', 'name']);
        });
        Rls::enable('companies');

        // Routing table: web address -> group. Read before the tenant is known,
        // so it is not under row-level security. Only the Organisation module
        // reads or writes it (enforced by an architecture test).
        Schema::create('domains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('host', 253)->unique();
            $table->string('kind', 20)->default('platform');
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index('group_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domains');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('groups');
    }
};
