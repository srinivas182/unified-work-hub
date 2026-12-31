<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Sprint 57H (ADR-0165): add-ons HQ sells on top of a package, such as payroll for a Starter
 * customer or priority support. Priced per person or flat a month, before VAT. Additive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hq_addons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 40)->unique();
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->string('pricing', 12); // per_person, flat
            $table->unsignedInteger('price_minor');
            $table->string('currency', 3)->default('ZAR');
            $table->string('module', 60)->nullable(); // the part of the hub it switches on, if any
            $table->string('status', 12)->default('draft'); // draft, published, retired
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('hq_subscription_addons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('group_id')->constrained('cp_groups', 'group_id')->cascadeOnDelete();
            $table->foreignUuid('addon_id')->constrained('hq_addons');
            $table->unsignedInteger('quantity')->default(1);
            $table->date('started_on');
            $table->date('ends_on')->nullable(); // removed: kept until the next charge, then gone
            $table->timestamps();
            $table->unique(['group_id', 'addon_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hq_subscription_addons');
        Schema::dropIfExists('hq_addons');
    }
};
