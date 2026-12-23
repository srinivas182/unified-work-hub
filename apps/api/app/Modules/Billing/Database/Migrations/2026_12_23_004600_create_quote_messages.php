<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Sprint 23C: the client can ask questions on a quote, and the company answers on the same quote. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_quote_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id');
            $table->foreignUuid('quote_id')->constrained('billing_quotes')->cascadeOnDelete();
            $table->string('from', 10); // staff, client
            $table->string('author_name', 120);
            $table->uuid('user_id')->nullable();
            $table->text('body');
            $table->timestampTz('created_at');
            $table->index(['group_id', 'quote_id', 'created_at']);
        });
        Rls::enable('billing_quote_messages', companyScoped: true);
    }

    public function down(): void
    {
        Rls::disable('billing_quote_messages');
        Schema::dropIfExists('billing_quote_messages');
    }
};
