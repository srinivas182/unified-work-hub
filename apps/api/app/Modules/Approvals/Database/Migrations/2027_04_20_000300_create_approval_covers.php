<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Batch C (ADR-0171): "While I'm away, send my approvals to…". A cover is a
 * person's, for the whole group, between two dates. Decisions made by a cover
 * say who they covered for. Expand-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_covers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('user_id'); // the person who's away
            $table->uuid('cover_user_id'); // who decides for them
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('note', 300)->nullable();
            $table->uuid('created_by');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'user_id', 'starts_on']);
            $table->index(['group_id', 'cover_user_id']);
        });
        Rls::enable('approval_covers');

        Schema::table('approval_decisions', function (Blueprint $table): void {
            $table->uuid('covering_for')->nullable(); // the away approver this decision stands in for
        });
    }

    public function down(): void
    {
        Schema::table('approval_decisions', fn (Blueprint $t) => $t->dropColumn('covering_for'));
        Rls::disable('approval_covers');
        Schema::dropIfExists('approval_covers');
    }
};
