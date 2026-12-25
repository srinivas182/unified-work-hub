<?php

declare(strict_types=1);

use App\Support\Tenancy\RlsPolicyRewrite;
use Illuminate\Support\Facades\DB;

/*
 * ADR-0111: every row-level security policy reads the tenant settings once per
 * query (a scalar sub-select), not once per row. The rewrite must keep what each
 * policy allows exactly the same, and roll back cleanly.
 */

$perRowSingle = "(group_id = (NULLIF(current_setting('app.group_id'::text, true), ''::text))::uuid)";
$perRowList = "(company_id = ANY ((string_to_array(NULLIF(current_setting('app.company_ids'::text, true), ''::text), ','::text))::uuid[]))";

it('leaves no policy reading a tenant setting for every row', function (): void {
    $policies = DB::select('SELECT tablename, policyname, qual, with_check FROM pg_policies WHERE schemaname = current_schema()');
    $perRow = [];
    foreach ($policies as $p) {
        foreach ([$p->qual, $p->with_check] as $expression) {
            if ($expression !== null && RlsPolicyRewrite::once($expression) !== $expression) {
                $perRow[] = $p->tablename.'.'.$p->policyname;
            }
        }
    }

    expect(count($policies))->toBeGreaterThan(100)
        ->and(array_values(array_unique($perRow)))->toBe([]);
});

it('wraps single ids and id lists so they are read once', function () use ($perRowSingle, $perRowList): void {
    expect(RlsPolicyRewrite::once($perRowSingle))
        ->toBe("(group_id = (SELECT (NULLIF(current_setting('app.group_id'::text, true), ''::text))::uuid))")
        ->and(RlsPolicyRewrite::once($perRowList))
        ->toBe("(company_id = ANY ((SELECT (string_to_array(NULLIF(current_setting('app.company_ids'::text, true), ''::text), ','::text))::uuid[])::uuid[]))");
});

it('does not wrap twice, and rolls back from what PostgreSQL stores', function () use ($perRowSingle, $perRowList): void {
    $once = RlsPolicyRewrite::once($perRowList);
    expect(RlsPolicyRewrite::once($once))->toBe($once);

    // PostgreSQL deparses the sub-selects with a column alias; the rollback reads that form.
    $storedSingle = "(group_id = ( SELECT (NULLIF(current_setting('app.group_id'::text, true), ''::text))::uuid AS \"nullif\"))";
    $storedList = "(company_id = ANY (( SELECT (string_to_array(NULLIF(current_setting('app.company_ids'::text, true), ''::text), ','::text))::uuid[] AS string_to_array)::uuid[]))";
    expect(RlsPolicyRewrite::perRow($storedSingle))->toBe($perRowSingle)
        ->and(RlsPolicyRewrite::perRow($storedList))->toBe($perRowList);
});

// What the rewritten policies allow is proved by IsolationTest and the cross-tenant tests, which run against them.
