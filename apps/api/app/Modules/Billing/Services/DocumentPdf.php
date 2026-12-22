<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteLine;
use App\Modules\Billing\Models\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;

/**
 * Quotes, invoices and credit notes as PDFs (Sprints 22B–22C), laid out like
 * the page in the app. Everything typed is escaped; the PDF engine fetches
 * nothing remote and runs no scripts.
 */
final class DocumentPdf
{
    /** @param array{name: string, color: string} $brand */
    public function quote(Quote $q, Settings $s, array $brand): string
    {
        $answer = null;
        if ($q->status === Quote::ACCEPTED && $q->answered_at !== null) {
            $answer = 'Accepted by '.$q->answered_by.' on '.$q->answered_at->setTimezone('Africa/Johannesburg')->format('j M Y, H:i')
                .($q->answered_via === 'whatsapp' ? ' on WhatsApp' : ' online').'.';
        }

        return $this->render([
            'title' => 'QUOTE', 'number' => $q->number, 'dates' => array_filter(['Date' => self::date($q->issued_on), 'Valid until' => self::date($q->valid_until)]),
            'to_label' => 'Quote for', 'bill_to' => $q->bill_to, 'about' => $q->title, 'registered' => $q->vat_registered, 'inclusive' => $q->prices_include_vat,
            'lines' => array_values(QuoteLine::query()->where('quote_id', $q->id)->orderBy('position')->get()->map(fn (QuoteLine $l): array => [
                'kind' => $l->kind, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor,
                'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code, 'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'total_minor' => $l->total_minor,
                'note' => $l->optional ? ($l->selected ? 'optional, chosen' : 'optional, not included') : null, 'muted' => $l->optional && ! $l->selected,
            ])->all()),
            'totals' => [$q->subtotal_minor, $q->vat_minor, $q->total_minor], 'notice' => $answer, 'notes' => $q->notes, 'terms' => $q->terms, 'extra' => null,
        ], $s, $brand);
    }

    /** @param array{name: string, color: string} $brand */
    public function invoice(Invoice $i, Settings $s, array $brand, ?string $creditedNumber): string
    {
        $credit = $i->kind === Invoice::CREDIT_NOTE;

        return $this->render([
            'title' => $credit ? 'CREDIT NOTE' : ($i->vat_registered ? 'TAX INVOICE' : 'INVOICE'), 'number' => $i->number ?? 'DRAFT',
            'dates' => array_filter(['Date' => self::date($i->issued_on), 'Due' => $credit ? null : self::date($i->due_on), 'For invoice' => $creditedNumber]),
            'to_label' => $credit ? 'Credit to' : 'Bill to', 'bill_to' => $i->bill_to, 'about' => $i->title, 'registered' => $i->vat_registered, 'inclusive' => $i->prices_include_vat,
            'lines' => array_values(InvoiceLine::query()->where('invoice_id', $i->id)->orderBy('position')->get()->map(fn (InvoiceLine $l): array => [
                'kind' => $l->kind, 'description' => $l->description, 'quantity_milli' => $l->quantity_milli, 'unit' => $l->unit, 'unit_price_minor' => $l->unit_price_minor,
                'discount_bp' => $l->discount_bp, 'vat_code' => $l->vat_code, 'vat_rate_bp' => $l->vat_rate_bp, 'net_minor' => $l->net_minor, 'total_minor' => $l->total_minor,
                'note' => null, 'muted' => false,
            ])->all()),
            'totals' => [$i->subtotal_minor, $i->vat_minor, $i->total_minor],
            'notice' => $credit && $i->credit_reason !== null ? 'Reason: '.$i->credit_reason : null,
            'notes' => $i->notes, 'terms' => $i->terms, 'extra' => ! $credit && $s->bank_details !== null ? ['How to pay', $s->bank_details."\nReference: ".($i->number ?? '')] : null,
        ], $s, $brand);
    }

    /**
     * @param  array{title: string, number: string, dates: array<string, string|null>, to_label: string, bill_to: array<string, string|null>, about: string|null, registered: bool, inclusive: bool,
     *   lines: list<array{kind: string, description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, discount_bp: int, vat_code: string, vat_rate_bp: int, net_minor: int, total_minor: int, note: string|null, muted: bool}>,
     *   totals: array{0: int, 1: int, 2: int}, notice: string|null, notes: string|null, terms: string|null, extra: array{0: string, 1: string}|null}  $v
     * @param  array{name: string, color: string}  $brand
     */
    private function render(array $v, Settings $s, array $brand): string
    {
        $e = static fn (?string $x): string => htmlspecialchars((string) $x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $nl = static fn (?string $x): string => nl2br($e($x), false);
        $money = static fn (int $minor): string => ($minor < 0 ? '-' : '').'R '.number_format(abs($minor) / 100, 2, '.', ' ');
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $brand['color']) === 1 ? $brand['color'] : '#1F4FD8';
        $registered = $v['registered'];

        $rows = '';
        foreach ($v['lines'] as $l) {
            if ($l['kind'] === 'heading') {
                $rows .= '<tr class="h"><td colspan="'.($registered ? 5 : 4).'">'.$e($l['description']).'</td></tr>';

                continue;
            }
            $qty = rtrim(rtrim(number_format($l['quantity_milli'] / 1000, 3, '.', ''), '0'), '.');
            $amount = $v['inclusive'] || ! $registered ? $l['total_minor'] : $l['net_minor'];
            $rows .= '<tr'.($l['muted'] ? ' class="off"' : '').'><td>'.$nl($l['description']).($l['note'] !== null ? ' <span class="opt">('.$e($l['note']).')</span>' : '')
                .($l['discount_bp'] > 0 ? '<br><small>'.($l['discount_bp'] / 100).'% off</small>' : '').'</td>'
                .'<td class="r">'.$e($qty).($l['unit'] !== null ? ' '.$e($l['unit']) : '').'</td><td class="r">'.$money($l['unit_price_minor']).'</td>'
                .($registered ? '<td class="r">'.($l['vat_code'] === 'standard' ? ($l['vat_rate_bp'] / 100).'%' : ($l['vat_code'] === 'zero' ? '0%' : 'Exempt')).'</td>' : '')
                .'<td class="r">'.$money($amount).'</td></tr>';
        }
        [$sub, $vat, $total] = $v['totals'];
        $totals = '<tr><td>'.($registered ? 'Total before VAT' : 'Subtotal').'</td><td class="r">'.$money($sub).'</td></tr>'
            .($registered ? '<tr><td>VAT '.(Vat::standardRate() / 100).'%</td><td class="r">'.$money($vat).'</td></tr>' : '')
            .'<tr class="t"><td>Total</td><td class="r">'.$money($total).'</td></tr>';
        $dates = '';
        foreach ($v['dates'] as $label => $value) {
            $dates .= '<br>'.$e($label).': '.$e($value);
        }
        $bill = $v['bill_to'];

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:16mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt;color:#1a1a1a}'
            .'.top{width:100%;border-bottom:3px solid '.$color.';padding-bottom:8px}.top td{vertical-align:top}'
            .'.name{font-size:13pt;font-weight:bold}.muted{color:#555}.title{font-size:20pt;font-weight:bold;color:'.$color.';text-align:right}'
            .'.lines{width:100%;border-collapse:collapse;margin-top:14px}.lines th{text-align:left;font-size:8pt;color:#555;border-bottom:1px solid #999;padding:4px}'
            .'.lines td{border-bottom:1px solid #e5e5e5;padding:5px 4px;vertical-align:top}.r{text-align:right}.h td{font-weight:bold;text-transform:uppercase;padding-top:10px}'
            .'.off td{color:#888}.opt{color:#888;font-size:8pt}.tot{width:45%;margin-left:55%;margin-top:10px;border-collapse:collapse}.tot td{padding:3px 4px}'
            .'.t td{border-top:2px solid '.$color.';font-weight:bold;font-size:12pt}.ok{margin-top:14px;padding:8px;background:#f1f5f9}'
            .'.cols{width:100%;margin-top:14px}.cols td{vertical-align:top;width:50%}h4{font-size:8pt;color:#555;text-transform:uppercase;margin:0 0 3px}'
            .'</style></head><body>'
            .'<table class="top"><tr><td><div class="name">'.$e($s->legal_name ?? $brand['name']).'</div><div class="muted">'.$nl($s->address)
            .($registered && $s->vat_number !== null ? '<br>VAT no. '.$e($s->vat_number) : '').($s->registration_number !== null ? '<br>Reg. no. '.$e($s->registration_number) : '')
            .($s->email !== null || $s->phone !== null ? '<br>'.$e(implode(' · ', array_filter([$s->email, $s->phone]))) : '').'</div></td>'
            .'<td><div class="title">'.$e($v['title']).'</div><div class="r muted">'.$e($v['number']).$dates.'</div></td></tr></table>'
            .'<table class="cols"><tr><td><h4>'.$e($v['to_label']).'</h4><b>'.$e($bill['name'] ?? '').'</b><br>'.$nl($bill['address'] ?? null).(isset($bill['email']) ? '<br>'.$e($bill['email']) : '')
            .(isset($bill['vat_number']) ? '<br>VAT no. '.$e($bill['vat_number']) : '').'</td><td>'.($v['about'] !== null ? '<h4>For</h4><b>'.$e($v['about']).'</b>' : '').'</td></tr></table>'
            .'<table class="lines"><tr><th>Description</th><th class="r">Qty</th><th class="r">Price</th>'.($registered ? '<th class="r">VAT</th>' : '').'<th class="r">Amount</th></tr>'.$rows.'</table>'
            .'<table class="tot">'.$totals.'</table>'
            .($registered && $v['inclusive'] ? '<p class="muted r">Prices include VAT.</p>' : '').(! $registered ? '<p class="muted r">No VAT charged.</p>' : '')
            .($v['notice'] !== null ? '<div class="ok">'.$e($v['notice']).'</div>' : '')
            .'<table class="cols"><tr><td>'.($v['extra'] !== null ? '<h4>'.$e($v['extra'][0]).'</h4>'.$nl($v['extra'][1]) : ($v['notes'] !== null ? '<h4>Notes</h4>'.$nl($v['notes']) : '')).'</td>'
            .'<td>'.($v['terms'] !== null ? '<h4>Terms</h4>'.$nl($v['terms']) : '').'</td></tr></table>'
            .($v['extra'] !== null && $v['notes'] !== null ? '<h4 style="margin-top:12px">Notes</h4>'.$nl($v['notes']) : '')
            .'</body></html>';

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([sys_get_temp_dir()]);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    private static function date(?Carbon $d): ?string
    {
        return $d?->format('j M Y');
    }
}
