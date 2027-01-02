<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 2 Jan 2027: on test servers, the emails a workspace would have sent to made-up addresses
 * (sample people), so testers can open invitations, resets and signing codes. Kept 7 days.
 * Never written in production (TestTwoFactorCode::active()). Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_test_mail', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->json('recipients');
            $table->string('subject', 300);
            $table->text('body');
            $table->timestamps();
            $table->index(['group_id', 'created_at']);
        });
        Rls::enable('platform_test_mail');
    }

    public function down(): void
    {
        Rls::disable('platform_test_mail');
        Schema::dropIfExists('platform_test_mail');
    }
};
