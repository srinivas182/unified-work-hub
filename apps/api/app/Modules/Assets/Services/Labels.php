<?php

declare(strict_types=1);

namespace App\Modules\Assets\Services;

use App\Modules\Assets\Models\Asset;
use App\Modules\Organisation\Contracts\Organisations;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Asset labels to print and stick on (Sprint 41C, ADR-0117): a QR code that
 * opens the asset (on the phone app or in any camera), with the tag and name
 * in plain text for when there is no phone to hand. A4, 3 across, 8 down,
 * the size of common 63.5 × 33.9 mm label sheets.
 */
final readonly class Labels
{
    public function __construct(private AssetsAccess $access, private Organisations $organisations) {}

    /** What a label's QR holds: the asset's page on the workspace's own address. */
    public static function link(string $base, string $assetId): string
    {
        return rtrim($base, '/').'/assets/'.$assetId;
    }

    /** The asset id in something scanned or typed: a label's link, an id, a tag or a registration. */
    public static function idIn(string $code): ?string
    {
        return preg_match('/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i', $code, $m) === 1 ? strtolower($m[1]) : null;
    }

    /** @param list<string> $ids empty for every asset in the company */
    public function pdf(string $companyId, array $ids, string $base): string
    {
        $this->access->assertSee($companyId);
        $assets = Asset::query()->where('company_id', $companyId)->where('status', '<>', 'retired')
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))->orderBy('tag')->limit(240)->get();
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd));
        $brand = $this->organisations->mailBrand($companyId);
        $cells = [];
        foreach ($assets as $a) {
            $svg = base64_encode($writer->writeString(self::link($base, $a->id)));
            $cells[] = '<td class="l"><table class="in"><tr><td class="q"><img src="data:image/svg+xml;base64,'.$svg.'"></td><td class="t"><b>'.$e($a->tag).'</b><br>'
                .$e(mb_strimwidth($a->name, 0, 40, '…')).($a->registration !== null && ! str_contains($a->name, $a->registration) ? '<br>'.$e($a->registration) : '')
                .'<br><small>'.$e($brand->name).'</small></td></tr></table></td>';
        }
        $rows = '';
        foreach (array_chunk($cells, 3) as $chunk) {
            $rows .= '<tr>'.implode('', array_pad($chunk, 3, '<td class="l"></td>')).'</tr>';
        }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page{margin:13mm 7mm}body{font-family:DejaVu Sans,sans-serif;margin:0}'
            .'table.sheet{border-collapse:collapse;table-layout:fixed;width:196mm}tr{page-break-inside:avoid}'
            .'td.l{width:65.3mm;height:33.9mm;padding:0 1.5mm;vertical-align:middle;border:0.2mm dashed #ddd;overflow:hidden}'
            .'table.in{border-collapse:collapse;width:100%}td.q{width:28mm;padding:0;vertical-align:middle}td.t{padding:0 0 0 2mm;vertical-align:middle;font-size:7.5pt;line-height:1.3}'
            .'img{width:27mm;height:27mm}.t b{font-size:12pt}small{color:#666;font-size:6.5pt}'
            .'</style></head><body><table class="sheet">'.($rows !== '' ? $rows : '<tr><td>No equipment to label.</td></tr>').'</table></body></html>';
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
