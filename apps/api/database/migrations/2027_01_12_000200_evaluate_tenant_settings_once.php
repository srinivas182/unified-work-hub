<?php

declare(strict_types=1);

use App\Support\Tenancy\RlsPolicyRewrite;
use Illuminate\Database\Migrations\Migration;

/**
 * Makes every row-level security policy read the tenant settings once per
 * query instead of once per row (ADR-0111).
 *
 * The expressions are wrapped in scalar sub-selects, which PostgreSQL runs as
 * a single InitPlan. What each policy allows does not change; only how often
 * `current_setting()` and `string_to_array()` run. Fully reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        RlsPolicyRewrite::apply(RlsPolicyRewrite::once(...));
    }

    public function down(): void
    {
        RlsPolicyRewrite::apply(RlsPolicyRewrite::perRow(...));
    }
};
