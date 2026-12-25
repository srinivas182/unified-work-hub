<?php

declare(strict_types=1);

use App\Support\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 47B (ADR-0136): My Buddy. Conversations, messages and drafted plans
 * are the person's own (own_only policy, like calendars and drives); the
 * assistant's name, picture, tone and language are set per group or company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buddy_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable(); // null: the group's own bot
            $table->string('name', 40)->default('Buddy');
            $table->string('avatar', 20)->default('sparkles'); // an icon key from a fixed list
            $table->string('tone', 12)->default('friendly'); // friendly, warm, brief, formal
            $table->string('language', 8)->default('en'); // en, zu, xh, af, st, tn, nso
            $table->boolean('whatsapp')->default(false); // staff can talk to it on the company's WhatsApp number
            $table->timestampsTz();
            $table->unique(['group_id', 'company_id']);
        });
        Rls::enable('buddy_settings');

        Schema::create('buddy_nicknames', function (Blueprint $table): void {
            $table->uuid('group_id');
            $table->uuid('user_id');
            $table->string('nickname', 40);
            $table->timestampsTz();
            $table->primary(['group_id', 'user_id']);
        });
        Rls::enable('buddy_nicknames');
        $me = Rls::id('user_id');
        DB::statement("CREATE POLICY own_only ON buddy_nicknames AS RESTRICTIVE USING (user_id = {$me}) WITH CHECK (user_id = {$me})");

        Schema::create('buddy_conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->uuid('user_id');
            $table->string('channel', 10)->default('app'); // app, phone, whatsapp
            $table->string('title', 120)->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'updated_at']);
        });
        Rls::enable('buddy_conversations');
        DB::statement("CREATE POLICY own_only ON buddy_conversations AS RESTRICTIVE USING (user_id = {$me}) WITH CHECK (user_id = {$me})");

        Schema::create('buddy_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->foreignUuid('conversation_id')->constrained('buddy_conversations')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->string('role', 10); // person, buddy
            $table->text('text');
            $table->uuid('plan_id')->nullable();
            $table->jsonb('looked_at')->default('[]'); // the read actions it used to answer
            $table->timestampTz('created_at');
            $table->index(['conversation_id', 'created_at']);
        });
        Rls::enable('buddy_messages');
        DB::statement("CREATE POLICY own_only ON buddy_messages AS RESTRICTIVE USING (user_id = {$me}) WITH CHECK (user_id = {$me})");

        Schema::create('buddy_plans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('group_id');
            $table->uuid('company_id')->nullable();
            $table->foreignUuid('conversation_id')->constrained('buddy_conversations')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->jsonb('steps'); // [{action, label, method, path, body, summary}]
            $table->string('summary', 500);
            $table->string('status', 10)->default('waiting'); // waiting, done, partly, failed, cancelled, expired
            $table->jsonb('results')->default('[]');
            $table->timestampTz('expires_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });
        Rls::enable('buddy_plans');
        DB::statement("CREATE POLICY own_only ON buddy_plans AS RESTRICTIVE USING (user_id = {$me}) WITH CHECK (user_id = {$me})");
    }

    public function down(): void
    {
        foreach (['buddy_plans', 'buddy_messages', 'buddy_conversations', 'buddy_nicknames', 'buddy_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
