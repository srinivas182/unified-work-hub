<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Sprint 30E (ADR-0081): what the website bot may say, the questions it
 * couldn't answer, and demos booked on the website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_website_answers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('question', 200);
            $table->text('answer');
            $table->timestamps();
        });
        Schema::create('hq_website_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('fingerprint', 64)->unique(); // the same question asked again counts up
            $table->string('question', 500);
            $table->unsignedInteger('times')->default(1);
            $table->timestamp('last_asked_at');
            $table->string('status', 10)->default('open'); // open, answered, ignored
            $table->timestamps();
            $table->index(['status', 'times']);
        });
        Schema::create('hq_demo_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('company', 120)->nullable();
            $table->date('day');
            $table->string('part', 10);
            $table->string('note', 500)->nullable();
            $table->string('status', 10)->default('new'); // new, booked, done, no_show
            $table->string('cell', 40);
            $table->timestamps();
            $table->index(['status', 'day']);
        });

        $now = now();
        $answers = [
            ['What is Unified Work Hub?', 'One place for your WhatsApp, email, chat, jobs, calendars, approvals and time targets, for one company or a group of companies. You set it up yourself by describing your business.'],
            ['Is there a free trial? Do I need a card?', 'Yes. You can try it free without a card. Describe your business on this page and we build a working hub for you to try straight away.'],
            ['Does it work with WhatsApp?', 'Yes. Your WhatsApp Business number comes into the shared inbox with your email, so the team answers from one place and nothing gets lost on someone’s phone.'],
            ['Where is my data kept? Is it POPIA compliant?', 'Your data is kept for your business only, apart from every other customer, and we follow POPIA: we collect the least personal data we can and never use your customers’ details to train AI.'],
            ['How do I pay?', 'By card or debit order, in rand, with a VAT invoice each month. You can change or stop your package any time.'],
            ['Can I run more than one company?', 'Yes. A group of companies shares one hub: each company keeps its own branding, people and work, and work can be sent between companies.'],
            ['Is there a phone app?', 'Yes. There’s a phone app for staff in the field, with photos that wait and send when you have signal.'],
            ['How long does setup take?', 'A few minutes. Describe your business and the hub suggests job types, forms and workflows. Nothing changes until you say yes.'],
        ];
        DB::table('hq_website_answers')->insert(array_map(fn (array $a): array => ['id' => (string) Str::uuid7(), 'question' => $a[0], 'answer' => $a[1], 'created_at' => $now, 'updated_at' => $now], $answers));
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_demo_requests');
        Schema::dropIfExists('hq_website_questions');
        Schema::dropIfExists('hq_website_answers');
    }
};
