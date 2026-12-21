<?php

declare(strict_types=1);

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

it('has an active company only when exactly one is in scope', function (): void {
    $group = (string) Str::uuid7();
    [$a, $b] = [(string) Str::uuid7(), (string) Str::uuid7()];

    expect((new TenantContext($group, [$a]))->activeCompanyId())->toBe($a)
        ->and((new TenantContext($group, [$a, $b]))->activeCompanyId())->toBeNull()
        ->and((new TenantContext($group))->activeCompanyId())->toBeNull()
        ->and((new TenantContext($group, [$a]))->canSeeCompany($b))->toBeFalse();
});

it('rejects values that are not UUIDs', function (string $group, array $companies): void {
    new TenantContext($group, $companies);
})->with([
    'bad group' => ['1; drop table jobs', []],
    'bad company' => [(string) Str::uuid7(), ["x' or '1'='1"]],
])->throws(InvalidArgumentException::class);
