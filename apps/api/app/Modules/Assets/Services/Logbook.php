<?php

declare(strict_types=1);

namespace App\Modules\Assets\Services;

use App\Modules\Assets\Models\Asset;
use App\Modules\Assets\Models\Trip;
use App\Modules\Assets\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;

/**
 * The SARS travel logbook for a vehicle and a tax year (Sprint 41C, ADR-0117).
 *
 * Follows the SARS eLogbook: opening and closing odometer for the year, and
 * for each business trip the date, opening and closing kilometres, where from
 * and to, and why. Private travel needs no details, so private trips show only
 * their kilometres. Kilometres nobody logged (gaps between trips) count as
 * private, the way SARS treats them.
 */
final readonly class Logbook
{
    public function __construct(private AssetsAccess $access, private People $people, private Organisations $organisations, private AuditTrail $audit) {}

    /** The SA tax year that holds this date: 1 March to the end of February. 2027 runs 1 Mar 2026 to 28 Feb 2027. */
    public static function taxYearOf(Carbon $on): int
    {
        return $on->month >= 3 ? $on->year + 1 : $on->year;
    }

    /**
     * @return array{asset: array{id: string, company_id: string, tag: string, name: string, registration: string|null, make: string|null, model: string|null, year: int|null},
     *   tax_year: int, from: string, to: string, opening_km: int|null, closing_km: int|null, total_km: int, business_km: int, private_km: int, unlogged_km: int,
     *   business_share: int|null, rows: list<array{date: string, opening_km: int, closing_km: int, km: int, purpose: string, from: string|null, to: string|null, reason: string|null, driver: string}>}
     */
    public function year(string $assetId, int $taxYear): array
    {
        $a = Asset::query()->find($assetId);
        if ($a === null || ! $this->access->canSee($a->company_id)) {
            throw new ProblemException(404, 'not_found', 'Not found', 'That vehicle isn’t there, or you can’t see it.');
        }
        $mine = $a->holder_id !== null && $a->holder_id === $this->access->userIdOrNull();
        if (! $mine && ! $this->access->can(Permissions::MANAGE, $a->company_id) && ! $this->access->can(Permissions::MAINTAIN, $a->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'The logbook is for the driver of this vehicle and the people who look after vehicles.');
        }
        $from = sprintf('%04d-03-01', $taxYear - 1);
        $to = Carbon::parse(sprintf('%04d-03-01', $taxYear))->subDay()->toDateString();
        $trips = Trip::query()->where('asset_id', $a->id)->whereBetween('trip_on', [$from, $to])->orderBy('trip_on')->orderBy('odometer_start')->get();
        $names = $this->people->names(array_values(array_unique($trips->pluck('driver_id')->all())));

        $opening = $trips->min('odometer_start');
        $closing = $trips->max('odometer_end');
        $total = $opening !== null && $closing !== null ? (int) $closing - (int) $opening : 0;
        $business = (int) $trips->where('purpose', 'business')->sum(fn (Trip $t): int => $t->odometer_end - $t->odometer_start);
        $loggedPrivate = (int) $trips->where('purpose', 'private')->sum(fn (Trip $t): int => $t->odometer_end - $t->odometer_start);
        $private = max(0, $total - $business);

        $rows = array_values($trips->map(fn (Trip $t): array => ['date' => $t->trip_on->toDateString(), 'opening_km' => $t->odometer_start, 'closing_km' => $t->odometer_end,
            'km' => $t->odometer_end - $t->odometer_start, 'purpose' => $t->purpose,
            'from' => $t->purpose === 'business' ? $t->from_place : null, 'to' => $t->purpose === 'business' ? $t->to_place : null,
            'reason' => $t->purpose === 'business' ? $t->reason : null, 'driver' => $names[$t->driver_id] ?? 'Someone'])->all());

        return ['asset' => ['id' => $a->id, 'company_id' => $a->company_id, 'tag' => $a->tag, 'name' => $a->name, 'registration' => $a->registration, 'make' => $a->make, 'model' => $a->model, 'year' => $a->year],
            'tax_year' => $taxYear, 'from' => $from, 'to' => $to, 'opening_km' => $opening !== null ? (int) $opening : null, 'closing_km' => $closing !== null ? (int) $closing : null,
            'total_km' => $total, 'business_km' => $business, 'private_km' => $private, 'unlogged_km' => max(0, $private - $loggedPrivate),
            'business_share' => $total > 0 ? (int) round($business / $total * 100) : null, 'rows' => $rows];
    }

    /** @param array<string, mixed> $y the year() result */
    public function csv(array $y): string
    {
        $cell = static function (mixed $v): string {
            $s = (string) $v;
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($s)) {
                $s = "'".$s; // no formulas from typed text
            }

            return '"'.str_replace('"', '""', $s).'"';
        };
        $line = static fn (array $cols): string => implode(',', array_map($cell, $cols));
        /** @var array{tag: string, name: string, registration: string|null} $asset */
        $asset = $y['asset'];
        $out = [
            $line(['SARS travel logbook', $asset['name'], $asset['registration'] ?? '', 'Tax year '.($y['tax_year'] - 1).'/'.substr((string) $y['tax_year'], 2)]),
            $line(['Opening km', $y['opening_km'] ?? '', 'Closing km', $y['closing_km'] ?? '', 'Total km', $y['total_km'], 'Business km', $y['business_km'], 'Private km', $y['private_km']]),
            '',
            $line(['Date', 'Opening km', 'Closing km', 'Km', 'Business or private', 'From', 'To', 'Reason', 'Driver']),
        ];
        /** @var list<array<string, mixed>> $rows */
        $rows = $y['rows'];
        foreach ($rows as $r) {
            $out[] = $line([$r['date'], $r['opening_km'], $r['closing_km'], $r['km'], $r['purpose'] === 'business' ? 'Business' : 'Private', $r['from'] ?? '', $r['to'] ?? '', $r['reason'] ?? '', $r['driver']]);
        }

        return "\u{FEFF}".implode("\r\n", $out)."\r\n";
    }

    /** @param array<string, mixed> $y the year() result */
    public function pdf(array $y, string $companyId): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $km = static fn (?int $n): string => $n === null ? '—' : number_format($n, 0, '.', ' ');
        $date = static fn (string $d): string => Carbon::parse($d)->format('j M Y');
        $brand = $this->organisations->mailBrand($companyId);
        $color = $brand->toView()['color'];
        /** @var array{tag: string, name: string, registration: string|null, make: string|null, model: string|null, year: int|null} $asset */
        $asset = $y['asset'];
        $rows = '';
        /** @var list<array{date: string, opening_km: int, closing_km: int, km: int, purpose: string, from: string|null, to: string|null, reason: string|null, driver: string}> $list */
        $list = $y['rows'];
        foreach ($list as $r) {
            $rows .= '<tr'.($r['purpose'] === 'private' ? ' class="p"' : '').'><td>'.$e($date($r['date'])).'</td><td class="n">'.$km($r['opening_km']).'</td><td class="n">'.$km($r['closing_km'])
                .'</td><td class="n">'.$km($r['km']).'</td><td>'.($r['purpose'] === 'business' ? $e($r['from'] ?? '').' → '.$e($r['to'] ?? '') : 'Private').'</td><td>'.$e($r['reason'] ?? '')
                .'</td><td>'.$e($r['driver']).'</td></tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="7">No trips logged in this tax year.</td></tr>';
        }
        $vehicle = trim(implode(' ', array_filter([$asset['year'] !== null ? (string) $asset['year'] : null, $asset['make'], $asset['model']])));
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:16mm 12mm}body{font-family:DejaVu Sans,sans-serif;font-size:9pt;color:#1a1a1a}'
            .'header{border-bottom:3px solid '.$e($color).';padding-bottom:6px;margin-bottom:10px}.co{font-size:12pt;font-weight:bold}'
            .'h1{font-size:15pt;margin:6px 0 2px}.sub{color:#555}'
            .'table{border-collapse:collapse;width:100%}td,th{border:1px solid #ccc;padding:3px 4px;text-align:left;vertical-align:top}th{background:#f3f4f6}'
            .'.n{text-align:right;white-space:nowrap}.p td{color:#666}.sum td{border:none;padding:2px 10px 2px 0}.sum b{font-size:12pt}'
            .'.note{color:#555;font-size:8pt;margin-top:8px}</style></head><body>'
            .'<header><span class="co">'.$e($brand->name).'</span></header>'
            .'<h1>Travel logbook, tax year '.$e(($y['tax_year'] - 1).'/'.substr((string) $y['tax_year'], 2)).'</h1>'
            .'<p class="sub">'.$e($asset['name']).($asset['registration'] !== null ? ' · '.$e($asset['registration']) : '').($vehicle !== '' ? ' · '.$e($vehicle) : '')
            .' · '.$e($date((string) $y['from'])).' to '.$e($date((string) $y['to'])).'</p>'
            .'<table class="sum"><tr><td>Opening km<br><b>'.$km($y['opening_km']).'</b></td><td>Closing km<br><b>'.$km($y['closing_km']).'</b></td>'
            .'<td>Total km<br><b>'.$km($y['total_km']).'</b></td><td>Business km<br><b>'.$km($y['business_km']).'</b></td><td>Private km<br><b>'.$km($y['private_km']).'</b></td>'
            .'<td>Business share<br><b>'.($y['business_share'] !== null ? $e($y['business_share']).'%' : '—').'</b></td></tr></table><br>'
            .'<table><thead><tr><th>Date</th><th class="n">Opening km</th><th class="n">Closing km</th><th class="n">Km</th><th>Trip</th><th>Reason</th><th>Driver</th></tr></thead><tbody>'
            .$rows.'</tbody></table>'
            .'<p class="note">Kilometres between trips that weren’t logged ('.$km($y['unlogged_km']).' km) are counted as private. Private trips need no details. '
            .'Travel between home and the usual place of work is private. Keep this logbook for five years.</p>'
            .'</body></html>';
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([sys_get_temp_dir()]);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return (string) $pdf->output();
    }

    /** Downloads of the logbook are audited: it shows where people drove. */
    public function downloaded(string $assetId, string $companyId, int $taxYear, string $format): void
    {
        $this->audit->record('assets.logbook.downloaded', 'asset', $assetId, $companyId, ['after' => ['tax_year' => $taxYear, 'format' => $format]]);
    }
}
