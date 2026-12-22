<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;

/**
 * Document numbers per company and kind (Q-0001, Q-0002…). The counter row is
 * locked while the number is taken, so two people never get the same number.
 * Call inside the transaction that saves the document.
 */
final readonly class Numbering
{
    public function __construct(private TenantContextManager $tenancy) {}

    public function next(string $companyId, string $kind, string $prefix): string
    {
        $group = $this->tenancy->current()->groupId ?? throw new \LogicException('No workspace.');
        DB::statement(
            'INSERT INTO billing_sequences (group_id, company_id, kind, last_number) VALUES (?, ?, ?, 0) ON CONFLICT DO NOTHING',
            [$group, $companyId, $kind],
        );
        $row = DB::table('billing_sequences')->where(['group_id' => $group, 'company_id' => $companyId, 'kind' => $kind])->lockForUpdate()->first();
        $number = (int) ($row->last_number ?? 0) + 1;
        DB::table('billing_sequences')->where(['group_id' => $group, 'company_id' => $companyId, 'kind' => $kind])->update(['last_number' => $number]);

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
