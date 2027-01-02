<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Illuminate\Support\Carbon;

/**
 * The checks on a supplier invoice before it's confirmed (Sprint 23D,
 * ADR-0053): the same invoice twice, the same file twice, a look-alike
 * (same supplier and amount within a week), no order, more than was
 * ordered, more than has arrived (three-way match), and a bank change
 * still being checked. Duplicates block; warnings need a person's reason.
 */
final readonly class InvoiceChecks
{
    public function __construct(private BankDetails $bank, private PurchasingSettings $settings) {}

    /** "INV-000123" and "inv 123" are the same number. */
    public static function numberKey(?string $number): ?string
    {
        if ($number === null) {
            return null;
        }
        $key = ltrim((string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($number)), '0');
        $key = (string) preg_replace('/^(taxinvoice|invoice|tax|inv|no)+0*/', '', $key);

        return $key === '' ? null : mb_substr($key, 0, 60);
    }

    /**
     * @return list<array{check: string, level: string, words: string, other?: array{id: string, reference: string}}>
     */
    public function for(SupplierInvoice $i): array
    {
        $out = [];
        $others = SupplierInvoice::query()->whereKeyNot($i->id)->where('status', '!=', SupplierInvoice::REJECTED);
        $sameSupplier = fn () => (clone $others)->where(fn ($q) => $i->supplier_id !== null
            ? $q->where('supplier_id', $i->supplier_id)->orWhere(fn ($w) => $w->whereNull('supplier_id')->where('supplier_vat_number', $i->supplier_vat_number ?? '-'))
            : $q->where('supplier_vat_number', $i->supplier_vat_number ?? '-')->orWhere('from_email', $i->from_email ?? '-'));

        $key = $i->number_key ?? self::numberKey($i->invoice_number);
        $dup = $key !== null ? $sameSupplier()->where('number_key', $key)->first() : null;
        if ($dup instanceof SupplierInvoice) {
            $out[] = ['check' => 'duplicate', 'level' => 'block', 'words' => self::alreadyInTheHub($dup),
                'other' => ['id' => $dup->id, 'reference' => $dup->reference]];
        }
        $sameFile = $i->file_hash !== null ? (clone $others)->where('file_hash', $i->file_hash)->first() : null;
        if ($sameFile instanceof SupplierInvoice && $sameFile->id !== $dup?->id) {
            $out[] = ['check' => 'same_file', 'level' => 'block', 'words' => "The same file arrived before as {$sameFile->reference}.", 'other' => ['id' => $sameFile->id, 'reference' => $sameFile->reference]];
        }
        if ($dup === null && $i->total_minor > 0 && $i->invoice_date !== null) {
            $like = $sameSupplier()->where('total_minor', $i->total_minor)
                ->whereBetween('invoice_date', [$i->invoice_date->copy()->subDays(7)->toDateString(), $i->invoice_date->copy()->addDays(7)->toDateString()])->first();
            if ($like instanceof SupplierInvoice) {
                $out[] = ['check' => 'look_alike', 'level' => 'warn', 'words' => "Looks like {$like->reference}: same supplier and amount within a week, but a different number.",
                    'other' => ['id' => $like->id, 'reference' => $like->reference]];
            }
        }

        $order = $i->order_id !== null ? PurchaseOrder::query()->find($i->order_id) : null;
        $tolerance = $i->company_id !== null ? ($this->settings->for($i->company_id)->match_tolerance_minor ?? 100) : 100;
        if (! $order instanceof PurchaseOrder) {
            $out[] = ['check' => 'no_order', 'level' => 'warn', 'words' => 'There’s no purchase order for this invoice. Make sure someone ordered it.'];
        } else {
            $billed = (int) SupplierInvoice::query()->where('order_id', $order->id)->whereKeyNot($i->id)->where('status', SupplierInvoice::CONFIRMED)->sum('total_minor');
            $total = $billed + $i->total_minor;
            if ($total > $order->total_minor + $tolerance) {
                $out[] = ['check' => 'over_order', 'level' => 'warn', 'words' => sprintf('%s on order %s, %s invoiced%s.', Lines::money($order->total_minor), $order->number,
                    Lines::money($total), $billed > 0 ? ' with earlier invoices' : '')];
            }
            if ($total > $order->received_minor + $tolerance) {
                $out[] = ['check' => 'not_received', 'level' => 'warn', 'words' => $order->received_minor === 0
                    ? "Nothing has arrived on {$order->number} yet."
                    : sprintf('Only %s of goods arrived on %s, %s invoiced.', Lines::money($order->received_minor), $order->number, Lines::money($total))];
            }
            if ($total <= $order->total_minor + $tolerance && $total <= $order->received_minor + $tolerance) {
                $out[] = ['check' => 'matched', 'level' => 'ok', 'words' => "Matches order {$order->number} and what arrived."];
            }
        }

        if ($i->supplier_id !== null && $this->bank->hasPendingChange($i->supplier_id)) {
            $out[] = ['check' => 'bank_change', 'level' => 'warn', 'words' => 'This supplier’s bank details changed and haven’t been checked by phone yet. Don’t pay until they are.'];
        }

        return $out;
    }

    /** Hold payment while a bank change is unchecked. */
    public function paymentHold(SupplierInvoice $i): bool
    {
        return $i->supplier_id !== null && $this->bank->hasPendingChange($i->supplier_id);
    }

    /**
     * Warnings still standing after the person's reasons (blocks can't be passed).
     *
     * @param  list<array{check: string, level: string, words: string}>  $checks
     * @param  array<string, string>  $reasons
     * @return list<array{check: string, level: string, words: string}>
     */
    public static function standing(array $checks, array $reasons): array
    {
        return array_values(array_filter($checks, fn (array $c): bool => $c['level'] === 'block' || ($c['level'] === 'warn' && trim($reasons[$c['check']] ?? '') === '')));
    }

    /** The plain words for a supplier invoice that's already in the hub (Sprint R3). */
    public static function alreadyInTheHub(SupplierInvoice $first): string
    {
        return 'This invoice from '.($first->supplier_name ?? 'this supplier')." is already in the hub ({$first->reference}).";
    }

    public static function stamp(): string
    {
        return Carbon::now()->toIso8601String();
    }
}
