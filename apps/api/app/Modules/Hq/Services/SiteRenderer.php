<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSitePage;
use Illuminate\Support\Carbon;
use League\CommonMark\CommonMarkConverter;

/**
 * Turns website pages built from blocks into complete HTML (Sprint 55C, ADR-0155), so search
 * engines and AI answer engines read the words without running any script. Every value is
 * escaped; Markdown is rendered with raw HTML stripped and unsafe links removed.
 */
final class SiteRenderer
{
    public const CSP = "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' https: data:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    /** The brand mark (Sprint 55E): a U joining three people, the third in amber for the client. */
    public const MARK = '<svg class="mark" viewBox="0 0 64 64" aria-hidden="true"><defs><linearGradient id="uwhg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#34D399"/><stop offset="1" stop-color="#0D9488"/></linearGradient></defs><rect width="64" height="64" rx="16" fill="url(#uwhg)"/><path d="M19 18v14a13 13 0 0 0 26 0V18" fill="none" stroke="#071A2F" stroke-width="6" stroke-linecap="round"/><circle cx="19" cy="17" r="5" fill="#fff" stroke="#071A2F" stroke-width="3"/><circle cx="45" cy="17" r="5" fill="#fff" stroke="#071A2F" stroke-width="3"/><circle cx="32" cy="45" r="5" fill="#FBBF24" stroke="#071A2F" stroke-width="3"/></svg>';

    private CommonMarkConverter $markdown;

    public function __construct()
    {
        $this->markdown = new CommonMarkConverter(['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
    }

    public static function origin(): string
    {
        $scheme = (string) config('uwh.web.scheme', 'https');
        $port = config('uwh.web.port');

        return $scheme.'://app.'.config('uwh.platform_domain').($port ? ':'.$port : '');
    }

    /** A published page, or a preview (never indexed). */
    public function page(HqSitePage $page, bool $preview = false): string
    {
        $url = self::origin().$page->path();
        $published = $page->published_at ?? Carbon::now();
        $section = $page->kind === 'blog' ? ['Blog', self::origin().'/blog'] : ['Solutions', self::origin().'/'];
        $graph = [
            ['@type' => 'Organization', '@id' => self::origin().'/#org', 'name' => 'Unified Work Hub', 'url' => self::origin().'/',
                'logo' => self::origin().'/icon-512.png', 'areaServed' => 'ZA'],
            ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => self::origin().'/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $section[0], 'item' => $section[1]],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $page->title, 'item' => $url],
            ]],
            $page->kind === 'blog'
                ? ['@type' => 'BlogPosting', 'headline' => $page->title, 'description' => $page->description, 'mainEntityOfPage' => $url,
                    'datePublished' => $published->toIso8601String(), 'dateModified' => $page->updated_at?->toIso8601String() ?? $published->toIso8601String(),
                    'author' => ['@id' => self::origin().'/#org'], 'publisher' => ['@id' => self::origin().'/#org'], 'inLanguage' => 'en-ZA',
                    'wordCount' => SiteBlocks::wordCount($page->blocks)]
                : ['@type' => 'WebPage', 'name' => $page->title, 'description' => $page->description, 'url' => $url, 'inLanguage' => 'en-ZA'],
        ];
        $faq = [];
        foreach ($page->blocks as $b) {
            if ($b['type'] === 'faq') {
                foreach ((array) ($b['items'] ?? []) as $item) {
                    $faq[] = ['@type' => 'Question', 'name' => (string) $item['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string) $item['a']]];
                }
            }
        }
        if ($faq !== []) {
            $graph[] = ['@type' => 'FAQPage', 'mainEntity' => $faq];
        }
        $meta = $page->kind === 'blog'
            ? '<p class="meta">'.self::e($published->format('j F Y')).' · '.max(1, (int) ceil(SiteBlocks::wordCount($page->blocks) / 220)).' min read</p>'
            : '';

        return $this->document(
            title: $page->title.' | Unified Work Hub',
            description: $page->description,
            url: $url,
            type: $page->kind === 'blog' ? 'article' : 'website',
            jsonLd: ['@context' => 'https://schema.org', '@graph' => $graph],
            body: $this->blocks($page->blocks, $meta),
            index: ! $preview && $page->status === 'published',
        );
    }

    /**
     * The blog's front page: newest posts first.
     *
     * @param  iterable<int, HqSitePage>  $posts
     */
    public function blogIndex(iterable $posts): string
    {
        $cards = '';
        foreach ($posts as $i => $post) {
            $tone = SiteBlocks::TONES[$i % count(SiteBlocks::TONES)];
            $cards .= '<a class="post t-'.$tone.'" href="'.self::e($post->path()).'"><span class="post-band"></span><h2>'.self::e($post->title).'</h2><p>'
                .self::e($post->description).'</p><span class="more">Read more →</span></a>';
        }
        if ($cards === '') {
            $cards = '<p class="lead">New articles are on their way.</p>';
        }
        $body = '<section class="hero t-emerald"><div class="wrap"><p class="eyebrow">Unified Work Hub blog</p><h1>Run your business without the chasing</h1>'
            .'<p class="lead">Practical guides for South African owners: WhatsApp, jobs, approvals, invoices, VAT and payroll.</p></div></section>'
            .'<section class="band"><div class="wrap grid3">'.$cards.'</div></section>'.$this->cta('Try it on your own business', '30 days free. No card needed.', 'Start free', '/sign-up', 'indigo');

        return $this->document('Blog | Unified Work Hub', 'Practical guides for South African business owners: WhatsApp, jobs, approvals, invoices, VAT and payroll.',
            self::origin().'/blog', 'website', ['@context' => 'https://schema.org', '@type' => 'Blog', 'name' => 'Unified Work Hub blog', 'url' => self::origin().'/blog'], $body, true);
    }

    /** @param  list<array<string, mixed>>  $blocks */
    private function blocks(array $blocks, string $meta): string
    {
        $html = '';
        foreach ($blocks as $i => $b) {
            $tone = (string) ($b['tone'] ?? SiteBlocks::TONES[$i % count(SiteBlocks::TONES)]);
            $html .= match ($b['type']) {
                'hero' => $this->hero($b, $tone, $i === 0, $meta),
                'text' => '<section class="band"><div class="wrap narrow prose">'.($b['heading'] !== '' ? '<h2>'.self::e((string) $b['heading']).'</h2>' : '')
                    .$this->markdown->convert((string) $b['markdown'])->getContent().'</div></section>',
                'features' => $this->cards($b, $tone, 'grid3', false),
                'steps' => $this->cards($b, $tone, 'grid3', true),
                'stats' => $this->stats($b, $tone),
                'faq' => $this->faq($b),
                'cta' => $this->cta((string) $b['title'], (string) $b['body'], (string) ($b['label'] ?: 'Start free'), (string) ($b['url'] ?: '/sign-up'), $tone),
                default => '',
            };
        }

        return $html;
    }

    /** @param array<string, mixed> $b */
    private function hero(array $b, string $tone, bool $first, string $meta): string
    {
        $tag = $first ? 'h1' : 'h2';
        $accent = $b['accent'] !== '' ? ' <span class="accent">'.self::e((string) $b['accent']).'</span>' : '';
        $cta = $b['cta_label'] !== '' ? '<p class="actions"><a class="btn" href="'.self::e((string) ($b['cta_url'] ?: '/sign-up')).'">'.self::e((string) $b['cta_label']).' →</a>'
            .'<a class="btn ghost" href="/build">See my hub in a minute</a></p>' : '';

        return '<section class="hero t-'.$tone.'"><div class="wrap">'.($b['eyebrow'] !== '' ? '<p class="eyebrow">'.self::e((string) $b['eyebrow']).'</p>' : '')
            ."<{$tag}>".self::e((string) $b['title']).$accent."</{$tag}>"
            .($b['body'] !== '' ? '<p class="lead">'.self::e((string) $b['body']).'</p>' : '').($first ? $meta : '').$cta.'</div></section>';
    }

    /** @param array<string, mixed> $b */
    private function cards(array $b, string $tone, string $grid, bool $numbered): string
    {
        $items = '';
        foreach ((array) $b['items'] as $n => $item) {
            $badge = $numbered ? '<span class="num">'.($n + 1).'</span>' : '<span class="dot"></span>';
            $items .= '<div class="card">'.$badge.'<h3>'.self::e((string) $item['title']).'</h3><p>'.self::e((string) $item['text']).'</p></div>';
        }

        return '<section class="band alt t-'.$tone.'"><div class="wrap">'.($b['heading'] !== '' ? '<h2 class="center">'.self::e((string) $b['heading']).'</h2>' : '')
            .(isset($b['intro']) && $b['intro'] !== '' ? '<p class="lead center">'.self::e((string) $b['intro']).'</p>' : '')
            .'<div class="'.$grid.'">'.$items.'</div></div></section>';
    }

    /** @param array<string, mixed> $b */
    private function stats(array $b, string $tone): string
    {
        $items = '';
        foreach ((array) $b['items'] as $item) {
            $items .= '<div class="stat"><strong>'.self::e((string) $item['value']).'</strong><span>'.self::e((string) $item['label']).'</span></div>';
        }

        return '<section class="band stats-band t-'.$tone.'"><div class="wrap">'.($b['heading'] !== '' ? '<h2 class="center">'.self::e((string) $b['heading']).'</h2>' : '')
            .'<div class="stats">'.$items.'</div></div></section>';
    }

    /** @param array<string, mixed> $b */
    private function faq(array $b): string
    {
        $items = '';
        foreach ((array) $b['items'] as $item) {
            $items .= '<details><summary>'.self::e((string) $item['q']).'</summary><p>'.self::e((string) $item['a']).'</p></details>';
        }

        return '<section class="band"><div class="wrap narrow"><h2 class="center">'.self::e((string) ($b['heading'] ?: 'Frequently asked questions')).'</h2>'.$items.'</div></section>';
    }

    private function cta(string $title, string $body, string $label, string $url, string $tone): string
    {
        return '<section class="band"><div class="wrap"><div class="cta t-'.self::e($tone).'"><h2>'.self::e($title).'</h2>'.($body !== '' ? '<p>'.self::e($body).'</p>' : '')
            .'<p class="actions"><a class="btn light" href="'.self::e($url).'">'.self::e($label).' →</a><a class="btn ghost" href="/build">See my hub in a minute</a></p>'
            .'<p class="promise">30 days free · No card needed · Money back on your first month</p></div></div></section>';
    }

    /** @param array<string, mixed> $jsonLd */
    private function document(string $title, string $description, string $url, string $type, array $jsonLd, string $body, bool $index): string
    {
        $robots = $index ? 'index, follow, max-image-preview:large' : 'noindex, nofollow';
        $og = self::origin().'/og-default.png';
        $ld = json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);

        return '<!DOCTYPE html><html lang="en-ZA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<title>'.self::e($title).'</title><meta name="description" content="'.self::e($description).'"><meta name="robots" content="'.$robots.'">'
            .'<link rel="canonical" href="'.self::e($url).'"><link rel="icon" href="/favicon.svg" type="image/svg+xml">'
            .'<meta property="og:type" content="'.$type.'"><meta property="og:title" content="'.self::e($title).'"><meta property="og:description" content="'.self::e($description).'">'
            .'<meta property="og:url" content="'.self::e($url).'"><meta property="og:image" content="'.self::e($og).'"><meta property="og:site_name" content="Unified Work Hub"><meta property="og:locale" content="en_ZA">'
            .'<meta name="twitter:card" content="summary_large_image"><meta name="theme-color" content="#071a2f">'
            .'<script type="application/ld+json">'.$ld.'</script><style>'.self::CSS.'</style></head><body>'
            .'<header class="top"><div class="wrap bar"><a class="brand" href="/">'.self::MARK.'Unified Work Hub</a><nav><a href="/#product">Product</a><a href="/#prices">Prices</a>'
            .'<a href="/blog">Blog</a><a href="/find-workspace">Sign in</a><a class="btn small" href="/sign-up">Start free</a></nav></div></header><main>'.$body.'</main>'
            .'<footer class="foot"><div class="wrap bar"><span>Made in South Africa by Gatsheni Holdings · Hosted in South Africa · POPIA</span><nav><a href="/">Home</a><a href="/blog">Blog</a>'
            .'<a href="/privacy">Privacy</a><a href="/security">Security</a><a href="/status">Status</a></nav></div></footer></body></html>';
    }

    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private const CSS = <<<'CSS'
*{box-sizing:border-box}body{margin:0;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#0f172a;background:#fff;line-height:1.6;-webkit-font-smoothing:antialiased}
a{color:inherit}.wrap{max-width:1120px;margin:0 auto;padding:0 20px}.narrow{max-width:760px}.center{text-align:center}
.top{position:sticky;top:0;z-index:10;background:rgba(7,26,47,.95);backdrop-filter:blur(8px);color:#fff;border-bottom:1px solid rgba(255,255,255,.08)}
.bar{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:64px;flex-wrap:wrap}.bar nav{display:flex;gap:18px;align-items:center;flex-wrap:wrap;font-size:14px;font-weight:600}
.bar nav a{text-decoration:none;opacity:.9}.brand{display:flex;align-items:center;gap:10px;font-weight:800;text-decoration:none}
.mark{width:32px;height:32px;flex:none}
.btn{display:inline-flex;align-items:center;gap:8px;min-height:48px;padding:0 22px;border-radius:12px;background:linear-gradient(90deg,#10b981,#14b8a6);color:#fff;font-weight:700;text-decoration:none;box-shadow:0 12px 28px -12px rgba(16,185,129,.7)}
.btn.small{min-height:38px;padding:0 14px;opacity:1}.btn.ghost{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.3);box-shadow:none}.btn.light{background:#fff;color:#0f172a}
.hero{position:relative;overflow:hidden;color:#fff;padding:88px 0 80px;background:#071a2f}.hero:before{content:"";position:absolute;inset:-40% -10% auto auto;width:720px;height:720px;border-radius:50%;background:radial-gradient(closest-side,var(--glow),transparent);opacity:.55}
.hero .wrap{position:relative}.hero h1,.hero h2{font-size:clamp(34px,5vw,58px);line-height:1.08;letter-spacing:-.02em;margin:14px 0;max-width:860px;font-weight:850}
.accent{background:linear-gradient(90deg,#6ee7b7,#99f6e4,#7dd3fc);-webkit-background-clip:text;background-clip:text;color:transparent}
.eyebrow{display:inline-block;margin:0;padding:5px 12px;border-radius:999px;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);font-size:13px;font-weight:600;color:#a7f3d0}
.lead{font-size:19px;color:#cbd5e1;max-width:720px}.band .lead{color:#475569;margin-left:auto;margin-right:auto}.meta{color:#94a3b8;font-size:14px}
.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:28px}
.band{padding:72px 0}.band.alt{background:#f8fafc}.band h2{font-size:clamp(26px,3.4vw,38px);line-height:1.15;letter-spacing:-.01em;margin:0 0 14px}
.grid3{display:grid;gap:20px;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));margin-top:36px}
.card{background:#fff;border-radius:18px;padding:24px;box-shadow:0 1px 2px rgba(15,23,42,.06);border:1px solid #e2e8f0}.card h3{margin:14px 0 6px;font-size:18px}.card p{margin:0;color:#475569}
.dot:after{content:"\2713";font-size:20px}.dot,.num{display:grid;place-items:center;width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,var(--a),var(--b));color:#fff;font-weight:800}
.stats-band{background:#071a2f;color:#fff}.stats{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));margin-top:24px}
.stat{padding:22px;border-radius:18px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1)}.stat strong{display:block;font-size:40px;line-height:1.1;background:linear-gradient(90deg,var(--a),var(--b));-webkit-background-clip:text;background-clip:text;color:transparent}.stat span{color:#cbd5e1}
details{border:1px solid #e2e8f0;border-radius:16px;padding:18px 20px;margin:12px 0}summary{cursor:pointer;font-weight:700;font-size:17px}details p{color:#475569;margin:12px 0 0}
.prose{font-size:18px;color:#1e293b}.prose h2{font-size:30px;margin-top:8px}.prose h3{font-size:22px;margin-top:32px}.prose a{color:#0f766e}.prose ul,.prose ol{padding-left:22px}.prose li{margin:6px 0}
.prose blockquote{margin:24px 0;padding:14px 20px;border-left:4px solid #10b981;background:#ecfdf5;border-radius:0 12px 12px 0}
.prose table{width:100%;border-collapse:collapse;margin:20px 0;font-size:16px}.prose th,.prose td{border-bottom:1px solid #e2e8f0;padding:10px;text-align:left}.prose th{background:#0f172a;color:#fff}
.cta{position:relative;overflow:hidden;text-align:center;color:#fff;padding:56px 24px;border-radius:28px;background:linear-gradient(135deg,var(--a),#14b8a6 55%,#4f46e5);box-shadow:0 30px 60px -30px rgba(15,23,42,.5)}
.cta h2{font-size:clamp(28px,3.6vw,40px);margin:0}.cta p{color:#ecfdf5}.cta .actions{justify-content:center}.promise{font-size:14px;opacity:.9}
.post{position:relative;display:block;overflow:hidden;padding:26px;border-radius:20px;border:1px solid #e2e8f0;text-decoration:none;background:#fff;transition:transform .15s,box-shadow .15s}
.post:hover{transform:translateY(-2px);box-shadow:0 18px 40px -20px rgba(15,23,42,.35)}.post-band{display:block;height:8px;margin:-26px -26px 20px;background:linear-gradient(90deg,var(--a),var(--b))}
.post h2{font-size:21px;margin:0 0 8px}.post p{color:#475569;margin:0 0 14px}.more{font-weight:700;color:#0f766e}
.foot{background:#0b1220;color:#94a3b8;font-size:14px;padding:12px 0}.foot nav a{text-decoration:none}
.t-emerald{--a:#10b981;--b:#14b8a6;--glow:rgba(16,185,129,.45)}.t-indigo{--a:#6366f1;--b:#8b5cf6;--glow:rgba(99,102,241,.45)}.t-amber{--a:#f59e0b;--b:#f97316;--glow:rgba(245,158,11,.4)}
.t-rose{--a:#f43f5e;--b:#fb923c;--glow:rgba(244,63,94,.4)}.t-sky{--a:#0ea5e9;--b:#06b6d4;--glow:rgba(14,165,233,.45)}
@media (max-width:640px){.hero{padding:56px 0}.band{padding:52px 0}.bar nav a:not(.btn){display:none}}
CSS;
}
