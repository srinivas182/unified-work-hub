<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ideas and issues (Sprint 18, ADR-0033). Rows belong to the group: everyone
 * in the group sees ideas and votes; an issue is seen by the person who
 * reported it and group admins. HQ gets a copy without the person's name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->string('kind', 6); // idea, issue
            $table->string('title', 140);
            $table->text('details')->nullable();
            $table->string('page', 200)->nullable(); // where in the app it was raised
            $table->uuid('created_by');
            $table->string('status', 12)->default('new'); // new, planned, working, done, declined
            $table->text('reply')->nullable();
            $table->unsignedInteger('votes')->default(0);
            $table->timestamp('sent_to_hq_at')->nullable();
            $table->timestamps();
            $table->index(['group_id', 'kind', 'status']);
        });
        Rls::enable('feedback_items');

        Schema::create('feedback_votes', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->uuid('item_id');
            $table->uuid('user_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['item_id', 'user_id']);
        });
        Rls::enable('feedback_votes');
    }

    public function down(): void
    {
        Rls::disable('feedback_votes');
        Rls::disable('feedback_items');
        Schema::dropIfExists('feedback_votes');
        Schema::dropIfExists('feedback_items');
    }
};
