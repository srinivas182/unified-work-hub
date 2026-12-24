<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Support\Documents\PaperPdf;

/**
 * An IRP5/IT3(a) for a person to keep or give to a tax practitioner
 * (Sprint 38B). SARS gets the same figures in the EMP501 file; this is the
 * person's copy, with the SARS codes beside each amount.
 */
final class TaxCertificatePdf
{
    private const NAMES = ['3601' => 'Salary', '3605' => 'Bonus and annual payments', '3606' => 'Commission', '3607' => 'Overtime', '3701' => 'Travel allowance',
        '3713' => 'Other allowances', '3810' => 'Medical aid paid by the company', '3817' => 'Pension paid by the company', '4001' => 'Pension fund', '4003' => 'Provident fund',
        '4005' => 'Medical aid', '4006' => 'Retirement annuity', '4472' => 'Company pension contributions', '4474' => 'Company medical aid contributions'];

    /** @param  array<string, mixed>  $c */
    public function render(array $c, int $year): string
    {
        $x = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $rand = static fn (int $m): string => 'R '.number_format(intdiv($m, 100), 0, '.', ' ');
        $cents = static fn (int $m): string => 'R '.number_format($m / 100, 2, '.', ' ');
        $rows = static function (array $codes) use ($x, $rand): string {
            $out = '';
            foreach ($codes as $code => $minor) {
                $out .= '<tr><td class="c">'.$x((string) $code).'</td><td>'.$x(self::NAMES[(string) $code] ?? 'Code '.$code).'</td><td class="r">'.$rand((int) $minor).'</td></tr>';
            }

            return $out;
        };
        /** @var array<int, int> $income */
        $income = $c['income'];
        /** @var array<int, int> $deductions */
        $deductions = $c['deductions'];
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:16mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt}'
            .'h1{font-size:18pt;margin:0}.m{color:#666;font-size:8.5pt}.r{text-align:right}.c{color:#666;width:44px}table{width:100%;border-collapse:collapse}'
            .'td{border-bottom:1px solid #e5e5e5;padding:4px 2px}h4{font-size:8pt;text-transform:uppercase;color:#555;margin:14px 0 3px}.box{background:#f3f5f9;padding:8px;margin-top:10px}</style></head><body>'
            .'<h1>'.$x((string) $c['type']).' tax certificate</h1><p class="m">Tax year 1 March '.($year - 1).' to 28 February '.$year.($c['complete'] ? '' : ' (so far, not final)').'</p>'
            .'<table><tr><td><b>Employer</b><br>'.$x((string) $c['employer']).'<br><span class="m">PAYE '.$x((string) $c['paye_reference']).'</span></td>'
            .'<td><b>Employee</b><br>'.$x((string) $c['name']).'<br><span class="m">'.$x((string) $c['employee_number']).' · certificate '.$x((string) $c['certificate']).'</span></td></tr></table>'
            .'<h4>Income</h4><table>'.$rows($income).'<tr><td class="c">3699</td><td><b>Gross taxable income</b></td><td class="r"><b>'.$rand((int) $c['gross_minor']).'</b></td></tr></table>'
            .'<h4>Deductions and contributions</h4><table>'.$rows($deductions).'</table>'
            .'<h4>Tax, UIF and SDL</h4><table><tr><td class="c">4102</td><td>PAYE</td><td class="r">'.$cents((int) $c['paye_minor']).'</td></tr>'
            .'<tr><td class="c">4141</td><td>UIF (you and the company)</td><td class="r">'.$cents((int) $c['uif_minor']).'</td></tr>'
            .'<tr><td class="c">4142</td><td>SDL (paid by the company)</td><td class="r">'.$cents((int) $c['sdl_minor']).'</td></tr></table>'
            .'<div class="box m">Amounts are rounded down to the rand except tax, UIF and SDL, as SARS asks. SARS gets the same figures from your employer and uses them to pre-fill your tax return.</div>'
            .'</body></html>';

        return PaperPdf::html($html);
    }
}
