<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Services\SiteRenderer;
use Illuminate\Http\Response;

/**
 * The public website pages, server-rendered for people, search engines and AI answer engines
 * (Sprint 55C, ADR-0155). The edge sends /solutions/*, /blog, /sitemap.xml, /robots.txt and
 * /llms.txt on the shared address here.
 */
final readonly class PublicSiteController
{
    public function __construct(private SiteRenderer $renderer) {}

    public function page(string $section, string $slug): Response
    {
        $page = HqSitePage::query()->where('kind', $section === 'blog' ? 'blog' : 'page')->where('slug', $slug)->where('status', 'published')->first();
        if ($page === null) {
            return self::html('<!DOCTYPE html><html lang="en-ZA"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Page not found | Unified Work Hub</title></head>'
                .'<body style="font-family:system-ui;padding:48px;text-align:center"><h1>We couldn’t find that page</h1><p><a href="/">Go to the home page</a> · <a href="/blog">Read the blog</a></p></body></html>', 404);
        }

        return self::html($this->renderer->page($page));
    }

    public function blog(): Response
    {
        $posts = HqSitePage::query()->where('kind', 'blog')->where('status', 'published')->orderByDesc('published_at')->limit(60)->get();

        return self::html($this->renderer->blogIndex($posts));
    }

    public function sitemap(): Response
    {
        $origin = SiteRenderer::origin();
        $urls = [[$origin.'/', now()->toDateString(), '1.0'], [$origin.'/blog', now()->toDateString(), '0.8'], [$origin.'/build', now()->toDateString(), '0.6'],
            [$origin.'/security', null, '0.3'], [$origin.'/privacy', null, '0.3'], [$origin.'/status', null, '0.2']];
        foreach (HqSitePage::query()->where('status', 'published')->orderByDesc('published_at')->limit(45000)->get(['kind', 'slug', 'updated_at']) as $p) {
            $urls[] = [$origin.$p->path(), $p->updated_at->toDateString(), $p->kind === 'page' ? '0.8' : '0.7'];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as [$loc, $mod, $priority]) {
            $xml .= '<url><loc>'.SiteRenderer::e($loc).'</loc>'.($mod !== null ? '<lastmod>'.$mod.'</lastmod>' : '').'<priority>'.$priority.'</priority></url>';
        }

        return new Response($xml.'</urlset>', 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=900']);
    }

    /** Everyone may read the public site, AI answer engines included; private areas are excluded. */
    public function robots(): Response
    {
        $origin = SiteRenderer::origin();
        $text = "User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /sign-in\nDisallow: /sign-up/confirm\n\n"
            ."# AI answer engines are welcome to read and quote the public site.\nUser-agent: GPTBot\nAllow: /\n\nUser-agent: ClaudeBot\nAllow: /\n\nUser-agent: PerplexityBot\nAllow: /\n\nUser-agent: Google-Extended\nAllow: /\n\n"
            ."Sitemap: {$origin}/sitemap.xml\n";

        return new Response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** A plain summary for AI assistants (llms.txt): what we are and where the key pages are. */
    public function llms(): Response
    {
        $origin = SiteRenderer::origin();
        $text = "# Unified Work Hub\n\n> One hub for South African businesses and groups of companies: WhatsApp and email in one inbox, jobs, approvals, time targets, quotes and invoices with VAT, books, payroll with SARS tables, staff and leave, field work and stock. Hosted in South Africa, POPIA by design. 30 days free, no card.\n\n"
            ."## Key pages\n- [Home]({$origin}/): what it does, prices in rand, FAQ\n- [Build my hub]({$origin}/build): a working hub from a few sentences\n- [Blog]({$origin}/blog): guides for South African owners\n- [Security]({$origin}/security) and [Privacy]({$origin}/privacy)\n\n## Solutions\n";
        foreach (HqSitePage::query()->where('status', 'published')->orderBy('kind')->orderByDesc('published_at')->limit(300)->get() as $p) {
            $text .= "- [{$p->title}]({$origin}{$p->path()}): {$p->description}\n";
        }

        return new Response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    private static function html(string $html, int $status = 200): Response
    {
        return new Response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => SiteRenderer::CSP,
            'Cache-Control' => $status === 200 ? 'public, max-age=300' : 'no-store']);
    }
}
