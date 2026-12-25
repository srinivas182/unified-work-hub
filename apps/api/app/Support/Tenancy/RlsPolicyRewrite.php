<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Rewrites existing row-level security policies between two equivalent forms
 * (ADR-0111):
 *
 * - per row: `group_id = NULLIF(current_setting('app.group_id', true), '')::uuid`
 * - once:    `group_id = (SELECT NULLIF(current_setting('app.group_id', true), '')::uuid)`
 *
 * The "once" form is a scalar sub-select that PostgreSQL evaluates a single
 * time per query (an InitPlan), so a report that reads 60,000 ledger lines
 * no longer parses the company list 60,000 times. Both forms allow exactly
 * the same rows; the rewrite works on PostgreSQL's own deparsed text, so it
 * only touches the patterns it recognises and leaves anything else alone.
 * Only tables owned by the migrating role are changed (test fixtures made by
 * another role keep the per-row form, which allows the same rows).
 */
final class RlsPolicyRewrite
{
    /** Matches the per-row list form, e.g. company_ids, guest_company_ids, grant_ids. */
    private const LIST = "\\(string_to_array\\(NULLIF\\(current_setting\\('app\\.(\\w+)'::text, true\\), ''::text\\), ','::text\\)\\)::uuid\\[\\]";

    /** Matches the per-row single-id form, e.g. group_id, user_id. */
    private const SINGLE = "\\(NULLIF\\(current_setting\\('app\\.(\\w+)'::text, true\\), ''::text\\)\\)::uuid";

    /**
     * @param  Closure(string): string  $rewrite
     */
    public static function apply(Closure $rewrite): void
    {
        /** @var list<object{tablename: string, policyname: string, qual: string|null, with_check: string|null}> $policies */
        $policies = DB::select(
            <<<'SQL'
                SELECT p.tablename, p.policyname, p.qual, p.with_check
                FROM pg_policies p
                JOIN pg_tables t ON t.schemaname = p.schemaname AND t.tablename = p.tablename
                WHERE p.schemaname = current_schema()
                  AND t.tableowner = current_user
                  AND (p.qual LIKE '%current_setting(%' OR p.with_check LIKE '%current_setting(%')
                SQL
        );

        foreach ($policies as $policy) {
            $parts = [];

            if ($policy->qual !== null && ($using = $rewrite($policy->qual)) !== $policy->qual) {
                $parts[] = "USING ({$using})";
            }

            if ($policy->with_check !== null && ($check = $rewrite($policy->with_check)) !== $policy->with_check) {
                $parts[] = "WITH CHECK ({$check})";
            }

            if ($parts === []) {
                continue;
            }

            // Names come from the catalogue, quoted as identifiers; the
            // expressions are PostgreSQL's own deparsed policy text.
            DB::statement(sprintf(
                'ALTER POLICY %s ON %s %s',
                self::identifier($policy->policyname),
                self::identifier($policy->tablename),
                implode(' ', $parts),
            ));
        }
    }

    /** Per-row form → evaluate-once form. Already-wrapped expressions are left as they are. */
    public static function once(string $expression): string
    {
        $expression = (string) preg_replace(
            '/(?<!SELECT )'.self::LIST.'/',
            "(SELECT (string_to_array(NULLIF(current_setting('app.$1'::text, true), ''::text), ','::text))::uuid[])::uuid[]",
            $expression,
        );

        return (string) preg_replace(
            '/(?<!SELECT )'.self::SINGLE.'/',
            "(SELECT (NULLIF(current_setting('app.$1'::text, true), ''::text))::uuid)",
            $expression,
        );
    }

    /** Evaluate-once form → per-row form (for rolling back). */
    public static function perRow(string $expression): string
    {
        $expression = (string) preg_replace(
            '/\\( SELECT '.self::LIST.'(?: AS [^)]+)?\\)::uuid\\[\\]/',
            "(string_to_array(NULLIF(current_setting('app.$1'::text, true), ''::text), ','::text))::uuid[]",
            $expression,
        );

        return (string) preg_replace(
            '/\\( SELECT '.self::SINGLE.'(?: AS [^)]+)?\\)/',
            "(NULLIF(current_setting('app.$1'::text, true), ''::text))::uuid",
            $expression,
        );
    }

    private static function identifier(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }
}
