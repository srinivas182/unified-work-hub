<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Settings;
use App\Support\Documents\PaperPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * A client statement as a PDF (Sprint 34C): the account with a running
 * balance, then how late what's left is (current, 30, 60, 90, over 90 days),
 * the amount due and how to pay. Everything typed is escaped.
 *
 * @phpstan-import-type Statement from Statements
 */
final class StatementPdf
{
    /**
     * @param  Statement  $s
     * @param  array{name: string, color: string}  $brand
     */
    public function render(array $s, Settings $settings, array $brand, Carbon $now): string
    {
        $e = static fn (?string $x): string => htmlspecialchars((string) $x, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $nl = static fn (?string $x): string => nl2br($e($x), false);
        $money = static fn (int $m): string => ($m < 0 ? '-' : '').'R '.number_format(abs($m) / 100, 2, '.', ' ');
        $date = static fn (string $d): string => CarbonImmutable::parse($d)->format('j M Y');
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $brand['color']) === 1 ? $brand['color'] : '#1F4FD8';

        $rows = '<tr class="muted"><td>'.$date($s['from']).'</td><td>Brought forward</td><td></td><td></td><td class="r">'.$money($s['opening_minor']).'</td></tr>';
        foreach ($s['lines'] as $l) {
            $rows .= '<tr><td>'.$date($l['date']).'</td><td>'.$e($l['kind']).' '.$e($l['number']).'</td><td class="r">'.($l['debit_minor'] !== 0 ? $money($l['debit_minor']) : '')
                .'</td><td class="r">'.($l['credit_minor'] !== 0 ? $money($l['credit_minor']) : '').'</td><td class="r">'.$money($l['balance_minor']).'</td></tr>';
        }
        $a = $s['ageing'];
        $ageing = '<tr><th>Not due yet</th><th>1–30 days late</th><th>31–60 days</th><th>61–90 days</th><th>Over 90 days</th><th>Amount due</th></tr><tr>'
            .'<td>'.$money($a['current']).'</td><td>'.$money($a['days_1_30']).'</td><td>'.$money($a['days_31_60']).'</td><td>'.$money($a['days_61_90']).'</td><td>'.$money($a['days_90_plus']).'</td>'
            .'<td class="due">'.$money($s['closing_minor']).'</td></tr>';

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:16mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt;color:#1a1a1a}'
            .'.top{width:100%;border-bottom:3px solid '.$color.';padding-bottom:8px}.top td{vertical-align:top}.name{font-size:13pt;font-weight:bold}.muted,.muted td{color:#555}'
            .'.title{font-size:20pt;font-weight:bold;color:'.$color.';text-align:right}.r{text-align:right}'
            .'.lines{width:100%;border-collapse:collapse;margin-top:14px}.lines th{text-align:left;font-size:8pt;color:#555;border-bottom:1px solid #999;padding:4px}'
            .'.lines th.r{text-align:right}.lines td{border-bottom:1px solid #e5e5e5;padding:5px 4px}.age{width:100%;border-collapse:collapse;margin-top:16px}.age th{font-size:8pt;color:#555;text-align:right;padding:4px;border-bottom:1px solid #999}'
            .'.age td{text-align:right;padding:6px 4px}.due{font-weight:bold;font-size:12pt;border-top:2px solid '.$color.'}h4{font-size:8pt;color:#555;text-transform:uppercase;margin:16px 0 3px}'
            .'</style></head><body>'
            .'<table class="top"><tr><td><div class="name">'.$e($settings->legal_name ?? $brand['name']).'</div><div class="muted">'.$nl($settings->address)
            .($settings->vat_number !== null ? '<br>VAT no. '.$e($settings->vat_number) : '').($settings->email !== null || $settings->phone !== null ? '<br>'.$e(implode(' · ', array_filter([$settings->email, $settings->phone]))) : '').'</div></td>'
            .'<td><div class="title">STATEMENT</div><div class="r muted">As at '.$date($s['to']).'<br>From '.$date($s['from']).'</div></td></tr></table>'
            .'<h4>Statement for</h4><b>'.$e($s['client']).'</b>'.($s['email'] !== null ? '<br>'.$e($s['email']) : '')
            .'<table class="lines"><tr><th>Date</th><th>What</th><th class="r">Charged</th><th class="r">Paid or credited</th><th class="r">Balance</th></tr>'.$rows.'</table>'
            .'<table class="age">'.$ageing.'</table>'
            .($settings->bank_details !== null && $s['closing_minor'] > 0 ? '<h4>How to pay</h4>'.$nl($settings->bank_details).'<br>Reference: the invoice number' : '')
            .'<p class="muted" style="margin-top:18px">Made on '.$now->setTimezone('Africa/Johannesburg')->format('j M Y').'. If something doesn’t look right, reply to the email this came with.</p>'
            .'</body></html>';

        return PaperPdf::html($html);
    }
}
