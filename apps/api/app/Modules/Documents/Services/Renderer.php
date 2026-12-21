<?php

declare(strict_types=1);

namespace App\Modules\Documents\Services;

use App\Support\Mail\MailBrand;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * Turns templates into documents and documents into PDFs. Merge values are
 * escaped for Markdown, and Markdown is rendered with raw HTML escaped and
 * unsafe links removed, so nothing a user types can run in the PDF. Remote
 * resources are switched off in the PDF engine (no external fetches).
 */
final class Renderer
{
    /** @param array<string, string> $values */
    public function merge(string $template, array $values): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z][a-z0-9_.]{0,60})\s*\}\}/i', function (array $m) use ($values): string {
            $value = $values[strtolower($m[1])] ?? null;

            return $value === null || $value === '' ? '\_\_\_\_\_\_\_\_' : $this->escape($value);
        }, $template);
    }

    /** @return list<string> merge fields used in a template */
    public function fields(string $template): array
    {
        preg_match_all('/\{\{\s*([a-z][a-z0-9_.]{0,60})\s*\}\}/i', $template, $m);

        return array_values(array_unique(array_map('strtolower', $m[1])));
    }

    public function html(string $markdown): string
    {
        return Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
    }

    /**
     * A branded PDF. $bodyHtml must be trusted output (from html() or our own markup).
     *
     * @param  list<array{name: string, text: string|null, image: string|null, at: string|null}>  $signatures
     */
    public function pdf(MailBrand $brand, string $title, string $bodyHtml, array $signatures = [], ?string $footer = null): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $color = $brand->toView()['color'];
        $sign = '';
        if ($signatures !== []) {
            $sign = '<h2>Signatures</h2><table class="sig">';
            foreach ($signatures as $s) {
                $mark = $s['image'] !== null ? '<img src="'.$e($s['image']).'" style="max-height:60px">' : '<span class="typed">'.$e((string) $s['text']).'</span>';
                $sign .= '<tr><td>'.$mark.'<br>'.$e($s['name']).($s['at'] !== null ? '<br><small>Signed '.$e($s['at']).'</small>' : '').'</td></tr>';
            }
            $sign .= '</table>';
        }
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:11pt;color:#1a1a1a;margin:0}'
            .'header{border-bottom:3px solid '.$color.';padding-bottom:8px;margin-bottom:16px}'
            .'header .name{font-size:14pt;font-weight:bold}h1{font-size:18pt}h2{font-size:13pt;margin-top:18px}'
            .'table{border-collapse:collapse;width:100%}td,th{border:1px solid #ccc;padding:4px;text-align:left;vertical-align:top}'
            .'.sig td{border:none;border-bottom:1px solid #999;padding:12px 4px}.typed{font-style:italic;font-size:16pt}'
            .'footer{position:fixed;bottom:-10px;left:0;right:0;font-size:8pt;color:#666}'
            .'</style></head><body>'
            .'<header>'.($brand->logoUrl !== null ? '' : '').'<span class="name">'.$e($brand->name).'</span></header>'
            .'<h1>'.$e($title).'</h1>'.$bodyHtml.$sign
            .($footer !== null ? '<footer>'.$e($footer).'</footer>' : '')
            .'</body></html>';

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([sys_get_temp_dir()]);
        $options->setDefaultFont('DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function escape(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", mb_substr($value, 0, 2000));

        return addcslashes($value, '\\`*_{}[]()#+-.!|<>~');
    }
}
