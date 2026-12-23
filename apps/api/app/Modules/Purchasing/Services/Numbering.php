<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\DB;

/** Request, order and delivery numbers per company (PR-0001, PO-0001, GRN-0001). Call inside the transaction that saves the document. */
final readonly class Numbering
{
    public function __construct(private TenantContextManager $tenancy) {}

    public function next(string $companyId, string $kind, string $prefix): string
    {
        $group = $this->tenancy->current()->groupId ?? throw new \LogicException('No workspace.');
        DB::statement('INSERT INTO purchasing_sequences (group_id, company_id, kind, last_number) VALUES (?, ?, ?, 0) ON CONFLICT DO NOTHING', [$group, $companyId, $kind]);
        $where = ['group_id' => $group, 'company_id' => $companyId, 'kind' => $kind];
        $row = DB::table('purchasing_sequences')->where($where)->lockForUpdate()->first();
        $number = (int) ($row->last_number ?? 0) + 1;
        DB::table('purchasing_sequences')->where($where)->update(['last_number' => $number]);

        return $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }
}
