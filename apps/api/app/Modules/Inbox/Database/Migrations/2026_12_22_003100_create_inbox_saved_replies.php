<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 20E: saved replies. Shared answers for one company (or the whole
 * group when company_id is empty), inserted with "/" while replying.
 * Placeholders like {first_name} are filled in when used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_saved_replies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->string('shortcut', 30);
            $table->string('title', 80);
            $table->text('body');
            $table->unsignedInteger('times_used')->default(0);
            $table->uuid('created_by');
            $table->timestamps();
            $table->index(['group_id', 'company_id']);
        });
        Rls::enable('inbox_saved_replies', companyScoped: true, groupWideRows: true);
    }

    public function down(): void
    {
        Rls::disable('inbox_saved_replies');
        Schema::dropIfExists('inbox_saved_replies');
    }
};
