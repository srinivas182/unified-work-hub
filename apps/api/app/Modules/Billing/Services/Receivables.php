<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Reminder;
use App\Modules\Billing\Permissions;

/**
 * "Who owes us" (Sprint 22D): every issued invoice with money still owed,
 * grouped by how late it is, with totals per client.
 */
final readonly class Receivables
{
    public const BUCKETS = ['not_due', 'days_1_30', 'days_31_60', 'days_61_90', 'days_90_plus'];

    public function __construct(private BillingAccess $access) {}

    /** @return array{buckets: array<string, int>, total_minor: int, clients: list<array<string, mixed>>, invoices: list<array<string, mixed>>, can_manage: bool} */
    public function board(string $companyId): array
    {
        $this->access->assert(Permissions::VIEW, $companyId, 'You can’t see this company’s invoices.');
        $invoices = Invoice::query()->where('company_id', $companyId)->where('kind', Invoice::INVOICE)->where('status', Invoice::ISSUED)->get();
        $ids = $invoices->pluck('id')->all();
        $credited = Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->where('status', Invoice::ISSUED)->whereIn('credited_invoice_id', $ids)
            ->groupBy('credited_invoice_id')->selectRaw('credited_invoice_id, sum(total_minor) as s')->pluck('s', 'credited_invoice_id')->all();
        $paid = Payment::query()->whereIn('invoice_id', $ids)->groupBy('invoice_id')->selectRaw('invoice_id, sum(amount_minor) as s')->pluck('s', 'invoice_id')->all();
        $reminded = Reminder::query()->whereIn('invoice_id', $ids)->groupBy('invoice_id')->selectRaw('invoice_id, max(sent_at) as last')->pluck('last', 'invoice_id')->all();
        $today = Quotes::today();
        $buckets = array_fill_keys(self::BUCKETS, 0);
        $rows = [];
        $clients = [];
        foreach ($invoices as $i) {
            $owed = $i->total_minor - (int) ($credited[$i->id] ?? 0) - (int) ($paid[$i->id] ?? 0);
            if ($owed <= 0) {
                continue;
            }
            $late = $i->due_on !== null && $i->due_on->lt($today) ? (int) $i->due_on->diffInDays($today) : 0;
            $bucket = match (true) {
                $late === 0 => 'not_due',
                $late <= 30 => 'days_1_30',
                $late <= 60 => 'days_31_60',
                $late <= 90 => 'days_61_90',
                default => 'days_90_plus',
            };
            $buckets[$bucket] += $owed;
            $name = (string) ($i->bill_to['name'] ?? 'No name');
            $key = $i->client_id ?? 'name:'.mb_strtolower($name);
            $clients[$key] ??= ['key' => $key, 'client_id' => $i->client_id, 'name' => $name, 'owed_minor' => 0, 'late_minor' => 0, 'invoices' => 0, 'oldest_days_late' => 0];
            $clients[$key]['owed_minor'] += $owed;
            $clients[$key]['late_minor'] += $late > 0 ? $owed : 0;
            $clients[$key]['invoices']++;
            $clients[$key]['oldest_days_late'] = max($clients[$key]['oldest_days_late'], $late);
            $last = $reminded[$i->id] ?? null;
            $rows[] = ['id' => $i->id, 'number' => $i->number, 'client_key' => $key, 'client' => $name, 'due_on' => $i->due_on?->toDateString(),
                'days_late' => $late, 'bucket' => $bucket, 'owed_minor' => $owed, 'total_minor' => $i->total_minor,
                'last_reminder_at' => is_string($last) ? (new \DateTimeImmutable($last))->format(DATE_ATOM) : null,
                'can_remind' => ($i->bill_to['email'] ?? null) !== null || ($i->bill_to['phone'] ?? null) !== null];
        }
        usort($rows, fn (array $a, array $b): int => [$b['days_late'], $b['owed_minor']] <=> [$a['days_late'], $a['owed_minor']]);
        $clientRows = array_values($clients);
        usort($clientRows, fn (array $a, array $b): int => [$b['late_minor'], $b['owed_minor']] <=> [$a['late_minor'], $a['owed_minor']]);

        return ['buckets' => $buckets, 'total_minor' => array_sum($buckets), 'clients' => $clientRows, 'invoices' => $rows,
            'can_manage' => $this->access->can(Permissions::MANAGE, $companyId)];
    }
}
