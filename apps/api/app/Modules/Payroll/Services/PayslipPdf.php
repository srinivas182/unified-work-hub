<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Models\PayRunLine;
use App\Modules\Payroll\Models\PaySettings;
use App\Support\Documents\PaperPdf;
use App\Support\Mail\MailBrand;
use Carbon\CarbonImmutable;

/**
 * A payslip as a PDF (Sprint 37C). It has what the BCEA (section 33) asks
 * for: the employer, the employee and their job, the period, pay and how it's
 * worked out, each deduction, and what's paid. Everything typed is escaped;
 * numbers on file show only their last four digits.
 */
final class PayslipPdf
{
    public function render(PayRunLine $line, PayRun $run, Employee $e, string $jobTitle, PaySettings $settings, MailBrand $brand): string
    {
        $x = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $money = static fn (int $m): string => ($m < 0 ? '-' : '').'R '.number_format(abs($m) / 100, 2, '.', ' ');
        $date = static fn (string $d): string => CarbonImmutable::parse($d)->format('j M Y');
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $brand->color) === 1 ? (string) $brand->color : '#1F4FD8';
        $s = $line->payslip;
        $rows = static function (array $lines) use ($x, $money): string {
            $out = '';
            foreach ($lines as $l) {
                $out .= '<tr><td>'.$x($l['name']).($l['sars_code'] ?? null ? ' <span class="m">'.$x($l['sars_code']).'</span>' : '').'</td><td class="r">'.$money((int) $l['amount_minor']).'</td></tr>';
            }

            return $out;
        };
        $deductions = '<tr><td>PAYE (income tax)</td><td class="r">'.$money($s['paye_minor']).'</td></tr><tr><td>UIF</td><td class="r">'.$money($s['uif_employee_minor']).'</td></tr>'.$rows($s['deductions']);
        $employer = '<tr><td>UIF</td><td class="r">'.$money($s['uif_employer_minor']).'</td></tr>'.($s['sdl_minor'] > 0 ? '<tr><td>SDL</td><td class="r">'.$money($s['sdl_minor']).'</td></tr>' : '').$rows($s['employer']);
        $hours = $line->inputs['hours'] ?? null;
        $ot = (float) ($line->inputs['overtime_hours'] ?? 0);
        $dbl = (float) ($line->inputs['double_hours'] ?? 0);
        $basis = $e->basis === 'hourly' ? 'Paid by the hour at '.$money($e->hourly_rate_minor ?? 0).($hours !== null ? ', '.$hours.' hours' : '') : 'Monthly salary '.$money($e->salary_minor ?? 0);
        $overtime = $ot > 0 || $dbl > 0 ? ' · Overtime: '.($ot > 0 ? $ot.' h at 1.5×' : '').($ot > 0 && $dbl > 0 ? ', ' : '').($dbl > 0 ? $dbl.' h at 2×' : '').' of '.$money($s['hourly_rate_minor']).' an hour' : '';

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:16mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt;color:#1a1a1a}.m{color:#666;font-size:8pt}.r{text-align:right}'
            .'.top{width:100%;border-bottom:3px solid '.$color.';padding-bottom:8px}.top td{vertical-align:top}.name{font-size:13pt;font-weight:bold}.title{font-size:20pt;font-weight:bold;color:'.$color.';text-align:right}'
            .'.who{width:100%;margin-top:10px}.who td{vertical-align:top;width:50%}h4{font-size:8pt;color:#555;text-transform:uppercase;margin:14px 0 3px}'
            .'.cols{width:100%;border-collapse:collapse}.cols>tbody>tr>td{vertical-align:top;width:50%;padding-right:10px}.t{width:100%;border-collapse:collapse}.t td{border-bottom:1px solid #e5e5e5;padding:4px 2px}'
            .'.tot td{font-weight:bold;border-top:1px solid #999;border-bottom:none}.net{margin-top:16px;padding:10px;background:#f3f5f9;border-left:4px solid '.$color.'}.net b{font-size:16pt}'
            .'</style></head><body>'
            .'<table class="top"><tr><td><div class="name">'.$x($brand->name).'</div><div class="m">'
            .($settings->paye_reference !== null ? 'PAYE '.$x($settings->paye_reference) : '').($settings->uif_reference !== null ? ' · UIF '.$x($settings->uif_reference) : '').'</div></td>'
            .'<td><div class="title">PAYSLIP</div><div class="r m">'.$x($run->label).'<br>Paid '.$date($run->pay_date->toDateString()).($run->number !== null ? '<br>Pay run '.$run->number : '').'</div></td></tr></table>'
            .'<table class="who"><tr><td><h4>Employee</h4><b>'.$x($line->name).'</b><br>'.$x($jobTitle).'<br><span class="m">'.$x($e->employee_number)
            .($e->id_last4 !== null ? ' · ID ending '.$x($e->id_last4) : '').'</span></td><td><h4>Period</h4>'.$date($run->period_start->toDateString()).' to '.$date($run->period_end->toDateString())
            .'<br><span class="m">'.$x($basis.$overtime).'</span></td></tr></table>'
            .'<table class="cols"><tr><td><h4>Earnings</h4><table class="t">'.$rows($s['earnings']).'<tr class="tot"><td>Gross pay</td><td class="r">'.$money($s['gross_minor']).'</td></tr></table></td>'
            .'<td><h4>Deductions</h4><table class="t">'.$deductions.'<tr class="tot"><td>Total</td><td class="r">'.$money($s['paye_minor'] + $s['uif_employee_minor'] + $s['deductions_minor']).'</td></tr></table></td></tr></table>'
            .'<div class="net">Net pay '.($e->bank_last4 !== null ? 'into the account ending '.$x($e->bank_last4) : '').'<br><b>'.$money($s['net_minor']).'</b></div>'
            .'<h4>The company also pays</h4><table class="t" style="width:50%">'.$employer.'</table>'
            .'<p class="m" style="margin-top:14px">Taxable pay this period '.$money($s['taxable_minor']).'. PAYE worked out with the SARS tables for the tax year ending February '.$s['tax_year'].'.'
            .($s['medical_credit_minor'] > 0 ? ' Medical scheme fees credit '.$money($s['medical_credit_minor']).'.' : '').'</p>'
            .'</body></html>';

        return PaperPdf::html($html);
    }
}
