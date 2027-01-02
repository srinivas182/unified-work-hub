<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteLine;

/**
 * Deposits on an accepted quote (Batch C, ADR-0171). Pure sums, no access
 * checks: Invoices asks and saves.
 *
 * - A deposit is part of the quote's total (VAT included). It's split over the
 *   quote's kinds of VAT in proportion, so a quote with zero-rated items gets a
 *   zero-rated part of the deposit. Deposit invoices are priced VAT-included,
 *   so each line's total is exactly its share and VAT is worked out from it.
 * - The final invoice keeps every line of the quote and takes each deposit off
 *   with a "Less deposit paid (INV-…)" line per kind of VAT whose before-VAT,
 *   VAT and total are exactly the deposit's (less any credit note on it), as
 *   negatives. The two invoices together charge the quote once, and the VAT on
 *   them adds up to the VAT on the quote.
 *
 * @phpstan-type DepositLine array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string, deposit_invoice_id: string, fixed: array{net_minor: int, vat_minor: int, total_minor: int, vat_rate_bp: int}}
 */
final class Deposits
{
    /**
     * The quote's total (VAT included) per kind of VAT, for the lines the client chose.
     *
     * @return array<string, int>
     */
    public static function quoteTotals(Quote $quote): array
    {
        $by = [];
        foreach (QuoteLine::query()->where('quote_id', $quote->id)->where('kind', 'item')->get() as $l) {
            if ($l->optional && ! $l->selected) {
                continue;
            }
            $code = $l->vat_code === 'none' ? 'standard' : $l->vat_code;
            $by[$code] = ($by[$code] ?? 0) + $l->total_minor;
        }
        arsort($by);

        return $by;
    }

    /**
     * Deposit invoices on the quote that still count: drafts and issued ones, less credit notes.
     *
     * @return list<Invoice>
     */
    public static function forQuote(string $quoteId): array
    {
        return array_values(Invoice::query()->where('quote_id', $quoteId)->where('kind', Invoice::INVOICE)->where('is_deposit', true)
            ->orderBy('created_at')->get()->all());
    }

    /** What the deposits on the quote add up to, VAT included, less credit notes on them. */
    public static function askedFor(string $quoteId): int
    {
        $total = 0;
        foreach (self::forQuote($quoteId) as $d) {
            $total += $d->total_minor - self::credited($d->id);
        }

        return $total;
    }

    public static function credited(string $invoiceId): int
    {
        return (int) Invoice::query()->where('credited_invoice_id', $invoiceId)->where('kind', Invoice::CREDIT_NOTE)->where('status', Invoice::ISSUED)->sum('total_minor');
    }

    public static function paid(string $invoiceId): int
    {
        return (int) Payment::query()->where('invoice_id', $invoiceId)->sum('amount_minor');
    }

    /**
     * Splits a deposit (VAT included) over the quote's kinds of VAT, in proportion.
     *
     * @param  array<string, int>  $totals  per kind of VAT, biggest first
     * @return array<string, int>
     */
    public static function split(int $amount, array $totals): array
    {
        $all = array_sum($totals);
        if ($all <= 0 || $amount <= 0) {
            return [];
        }
        $out = [];
        $left = $amount;
        $codes = array_keys($totals);
        foreach ($codes as $i => $code) {
            $share = $i === count($codes) - 1 ? $left : intdiv(2 * $amount * $totals[$code] + $all, 2 * $all);
            $share = min($share, $left);
            $left -= $share;
            if ($share > 0) {
                $out[$code] = $share;
            }
        }

        return $out;
    }

    /**
     * The lines of a deposit invoice.
     *
     * @param  array<string, int>  $shares  per kind of VAT
     * @return list<array{kind: string, description: string, item_id: string|null, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string}>
     */
    public static function depositLines(Quote $quote, array $shares, ?int $percentBp): array
    {
        $what = 'Deposit'.($percentBp !== null ? ' ('.self::percent($percentBp).')' : '').' for quote '.$quote->number.($quote->title !== null && $quote->title !== '' ? ': '.$quote->title : '');
        $lines = [];
        foreach ($shares as $code => $share) {
            $lines[] = ['kind' => 'item', 'description' => mb_substr($what.(count($shares) > 1 ? self::codeSuffix($code) : ''), 0, 500), 'item_id' => null,
                'quantity_milli' => 1000, 'unit' => null, 'unit_price_minor' => $share, 'discount_bp' => 0, 'vat_code' => $code];
        }

        return $lines;
    }

    /**
     * "Less deposit paid (INV-…)" lines for the final invoice: one per issued deposit and kind of VAT.
     *
     * @return list<DepositLine>
     */
    public static function deductionLines(string $quoteId): array
    {
        $out = [];
        foreach (self::forQuote($quoteId) as $d) {
            if ($d->status !== Invoice::ISSUED) {
                continue;
            }
            $notes = Invoice::query()->where('credited_invoice_id', $d->id)->where('kind', Invoice::CREDIT_NOTE)->where('status', Invoice::ISSUED)->pluck('id')->all();
            $by = [];
            foreach (InvoiceLine::query()->where('invoice_id', $d->id)->where('kind', 'item')->get() as $l) {
                $by[$l->vat_code] ??= ['net_minor' => 0, 'vat_minor' => 0, 'total_minor' => 0, 'vat_rate_bp' => $l->vat_rate_bp];
                $by[$l->vat_code]['net_minor'] += $l->net_minor;
                $by[$l->vat_code]['vat_minor'] += $l->vat_minor;
                $by[$l->vat_code]['total_minor'] += $l->total_minor;
            }
            foreach (InvoiceLine::query()->whereIn('invoice_id', $notes)->where('kind', 'item')->get() as $l) {
                $by[$l->vat_code] ??= ['net_minor' => 0, 'vat_minor' => 0, 'total_minor' => 0, 'vat_rate_bp' => $l->vat_rate_bp];
                $by[$l->vat_code]['net_minor'] -= $l->net_minor;
                $by[$l->vat_code]['vat_minor'] -= $l->vat_minor;
                $by[$l->vat_code]['total_minor'] -= $l->total_minor;
            }
            $paid = self::paid($d->id) >= $d->total_minor - self::credited($d->id);
            $label = $paid ? "Less deposit paid ({$d->number})" : "Less deposit ({$d->number}, not paid yet)";
            foreach ($by as $code => $sum) {
                if ($sum['total_minor'] <= 0) {
                    continue;
                }
                $out[] = ['kind' => 'item', 'description' => $label.(count($by) > 1 ? self::codeSuffix($code) : ''), 'item_id' => null, 'quantity_milli' => 1000, 'unit' => null,
                    'unit_price_minor' => -$sum['total_minor'], 'discount_bp' => 0, 'vat_code' => $code, 'deposit_invoice_id' => $d->id,
                    'fixed' => ['net_minor' => -$sum['net_minor'], 'vat_minor' => -$sum['vat_minor'], 'total_minor' => -$sum['total_minor'], 'vat_rate_bp' => $sum['vat_rate_bp']]];
            }
        }

        return $out;
    }

    public static function percent(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, '.', ''), '0'), '.').'%';
    }

    private static function codeSuffix(string $code): string
    {
        return match ($code) {
            'zero' => ' (zero-rated items)',
            'exempt' => ' (VAT-exempt items)',
            default => ' (items with VAT)',
        };
    }
}
