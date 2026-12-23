<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Organisation\Contracts\Organisations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The addresses suppliers send invoices to (Sprint 23C): one per company and
 * one for the whole group, {slug}.{token}@in.… like forwarding addresses.
 * Invoices to the group's address are routed to the right company.
 */
final readonly class InvoiceAddresses
{
    public function __construct(private Organisations $organisations) {}

    /** @return array{company_id: string|null, address: string} */
    public function for(?string $companyId): array
    {
        $group = $this->organisations->currentGroup() ?? throw new \LogicException('No workspace.');
        $row = DB::table('purchasing_invoice_addresses')->where('group_id', $group->id)
            ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))->first();
        $token = $row !== null ? (string) $row->token : null;
        if ($token === null) {
            $token = (string) preg_replace('/[^a-z0-9]/', 'x', strtolower(Str::random(12)));
            DB::table('purchasing_invoice_addresses')->insertOrIgnore(['token' => $token, 'group_id' => $group->id, 'company_id' => $companyId, 'created_at' => Carbon::now()]);
            $again = DB::table('purchasing_invoice_addresses')->where('group_id', $group->id)
                ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))->first();
            $token = (string) ($again->token ?? $token);
        }

        return ['company_id' => $companyId, 'address' => "{$group->slug}.{$token}@".config('uwh.inbox.inbound_domain')];
    }

    /** @return object{token: string, group_id: string, company_id: string|null}|null */
    public static function find(string $token): ?object
    {
        /** @var object{token: string, group_id: string, company_id: string|null}|null */
        return DB::table('purchasing_invoice_addresses')->where('token', $token)->first();
    }
}
