<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 45C (ADR-0129): single sign-on with the company's own identity
 * provider (Microsoft Entra ID, Google Workspace, or any OpenID Connect
 * provider such as Okta). One per workspace; the client secret is encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sso_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id')->unique();
            $table->string('kind', 10); // microsoft, google, oidc
            $table->string('label', 60);
            $table->string('issuer', 300);
            $table->string('client_id', 200);
            $table->text('client_secret'); // encrypted
            $table->jsonb('domains')->default('[]');
            $table->boolean('enabled')->default(false);
            $table->boolean('required')->default(false); // only company sign-in for these domains (owners can still use a password)
            $table->boolean('trust_two_step')->default(true); // the provider asks for two-step, so we don't ask again
            $table->string('join_role', 40)->nullable(); // new people from these domains join with this role
            $table->uuid('join_company_id')->nullable();
            $table->timestamp('tested_at')->nullable();
            $table->timestamps();
        });
        Rls::enable('sso_settings');
    }

    public function down(): void
    {
        Schema::dropIfExists('sso_settings');
    }
};
