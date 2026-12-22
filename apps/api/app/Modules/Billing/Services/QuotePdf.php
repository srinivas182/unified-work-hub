<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Quote;
use App\Modules\Billing\Models\QuoteLine;
use App\Modules\Billing\Models\Settings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;

/**
 * The quote as a PDF (Sprint 22B), laid out like the page in the app.
 * Everything typed is escaped; the PDF engine fetches nothing remote and runs
 * no scripts.
 */
final class QuotePdf
{
    /** @param array{name: string, color: string} $brand */
    public function render(Quote $q, Settings $s, array $brand): string
    {
        $e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $nl = static fn (?string $v): string => nl2br($e($v), false);
        $money = static fn (int $minor): string => 'R '.number_format($minor / 100, 2, '.', ' ');
        $date = static fn (?Carbon $d): string => $d?->format('j M Y') ?? '';
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $brand['color']) === 1 ? $brand['color'] : '#1F4FD8';
        $registered = $q->vat_registered;
        $lines = QuoteLine::query()->where('quote_id', $q->id)->orderBy('position')->get();

        $rows = '';
        foreach ($lines as $l) {
            if ($l->kind === 'heading') {
                $rows .= '<tr class="h"><td colspan="'.($registered ? 5 : 4).'">'.$e($l->description).'</td></tr>';

                continue;
            }
            $qty = rtrim(rtrim(number_format($l->quantity_milli / 1000, 3, '.', ''), '0'), '.');
            $amount = $q->prices_include_vat || ! $registered ? $l->total_minor : $l->net_minor;
            $label = $l->optional ? ($l->selected ? ' <span class="opt">(optional, chosen)</span>' : ' <span class="opt">(optional, not included)</span>') : '';
            $rows .= '<tr'.($l->optional && ! $l->selected ? ' class="off"' : '').'><td>'.$nl($l->description).$label.($l->discount_bp > 0 ? '<br><small>'.($l->discount_bp / 100).'% off</small>' : '').'</td>'
                .'<td class="r">'.$e($qty).($l->unit !== null ? ' '.$e($l->unit) : '').'</td><td class="r">'.$money($l->unit_price_minor).'</td>'
                .($registered ? '<td class="r">'.($l->vat_code === 'standard' ? ($l->vat_rate_bp / 100).'%' : ($l->vat_code === 'zero' ? '0%' : 'Exempt')).'</td>' : '')
                .'<td class="r">'.$money($amount).'</td></tr>';
        }
        $bill = $q->bill_to;
        $totals = '<tr><td>'.($registered ? 'Total before VAT' : 'Subtotal').'</td><td class="r">'.$money($q->subtotal_minor).'</td></tr>'
            .($registered ? '<tr><td>VAT '.(Vat::standardRate() / 100).'%</td><td class="r">'.$money($q->vat_minor).'</td></tr>' : '')
            .'<tr class="t"><td>Total</td><td class="r">'.$money($q->total_minor).'</td></tr>';
        $answer = '';
        if ($q->status === Quote::ACCEPTED && $q->answered_at !== null) {
            $answer = '<div class="ok">Accepted by '.$e($q->answered_by).' on '.$e($q->answered_at->setTimezone('Africa/Johannesburg')->format('j M Y, H:i'))
                .($q->answered_via === 'whatsapp' ? ' on WhatsApp' : ' online').'.</div>';
        }

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:16mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt;color:#1a1a1a}'
            .'.top{width:100%;border-bottom:3px solid '.$color.';padding-bottom:8px}.top td{vertical-align:top}'
            .'.name{font-size:13pt;font-weight:bold}.muted{color:#555}.title{font-size:20pt;font-weight:bold;color:'.$color.';text-align:right}'
            .'.lines{width:100%;border-collapse:collapse;margin-top:14px}.lines th{text-align:left;font-size:8pt;color:#555;border-bottom:1px solid #999;padding:4px}'
            .'.lines td{border-bottom:1px solid #e5e5e5;padding:5px 4px;vertical-align:top}.r{text-align:right}.h td{font-weight:bold;text-transform:uppercase;padding-top:10px}'
            .'.off td{color:#888}.opt{color:#888;font-size:8pt}.tot{width:45%;margin-left:55%;margin-top:10px;border-collapse:collapse}.tot td{padding:3px 4px}'
            .'.t td{border-top:2px solid '.$color.';font-weight:bold;font-size:12pt}.ok{margin-top:14px;padding:8px;background:#ecfdf5;color:#065f46}'
            .'.cols{width:100%;margin-top:14px}.cols td{vertical-align:top;width:50%}h4{font-size:8pt;color:#555;text-transform:uppercase;margin:0 0 3px}'
            .'</style></head><body>'
            .'<table class="top"><tr><td><div class="name">'.$e($s->legal_name ?? $brand['name']).'</div><div class="muted">'.$nl($s->address)
            .($registered && $s->vat_number !== null ? '<br>VAT no. '.$e($s->vat_number) : '').($s->registration_number !== null ? '<br>Reg. no. '.$e($s->registration_number) : '')
            .($s->email !== null || $s->phone !== null ? '<br>'.$e(implode(' · ', array_filter([$s->email, $s->phone]))) : '').'</div></td>'
            .'<td><div class="title">QUOTE</div><div class="r muted">'.$e($q->number).'<br>Date: '.$e($date($q->issued_on)).($q->valid_until !== null ? '<br>Valid until: '.$e($date($q->valid_until)) : '').'</div></td></tr></table>'
            .'<table class="cols"><tr><td><h4>Quote for</h4><b>'.$e($bill['name'] ?? '').'</b><br>'.$nl($bill['address'] ?? null).(isset($bill['email']) ? '<br>'.$e($bill['email']) : '')
            .(isset($bill['vat_number']) ? '<br>VAT no. '.$e($bill['vat_number']) : '').'</td><td><h4>For</h4><b>'.$e($q->title).'</b></td></tr></table>'
            .'<table class="lines"><tr><th>Description</th><th class="r">Qty</th><th class="r">Price</th>'.($registered ? '<th class="r">VAT</th>' : '').'<th class="r">Amount</th></tr>'.$rows.'</table>'
            .'<table class="tot">'.$totals.'</table>'
            .($registered && $q->prices_include_vat ? '<p class="muted r">Prices include VAT.</p>' : '').(! $registered ? '<p class="muted r">No VAT charged.</p>' : '')
            .$answer
            .'<table class="cols"><tr><td>'.($q->notes !== null ? '<h4>Notes</h4>'.$nl($q->notes) : '').'</td><td>'.($q->terms !== null ? '<h4>Terms</h4>'.$nl($q->terms) : '').'</td></tr></table>'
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
}
