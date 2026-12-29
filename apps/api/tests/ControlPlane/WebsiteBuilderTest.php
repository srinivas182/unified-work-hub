<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\SiteRenderer;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/* Sprint 55C (ADR-0155): website pages from blocks in HQ, server-rendered for search and answer engines. */
function siteStaff(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role), 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();

    return $staff;
}

function siteAs(HqStaff $staff): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, 0)])->assertOk();
}

function siteApi(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeader('Origin', 'http://hq.uwh.test')->json($method, 'http://hq.uwh.test/api/v1/hq/'.$path, $body);
}

function sitePageBody(array $over = []): array
{
    return array_merge([
        'kind' => 'page', 'slug' => 'job-card-app', 'title' => 'Job card app for South African technicians',
        'description' => 'Send jobs to technicians on their phones, with photos, signatures and invoices sent the moment the job is done.',
        'keyword' => 'job card app',
        'blocks' => [
            ['type' => 'hero', 'eyebrow' => 'Field service', 'title' => 'The job card app your technicians will use', 'body' => 'A job card app that works offline.', 'cta_label' => 'Start free', 'cta_url' => '/sign-up'],
            ['type' => 'text', 'heading' => 'Why paper job cards fail', 'markdown' => "Paper gets **lost**.\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1)) and [good](/sign-up)"],
            ['type' => 'faq', 'items' => [['q' => 'Does it work without signal?', 'a' => 'Yes, it saves and syncs later.']]],
            ['type' => 'cta', 'title' => 'Try it on your next job'],
        ],
    ], $over);
}

it('lets site people build, preview and publish a page, and keeps others out', function (): void {
    $owner = siteStaff('owner');
    $support = siteStaff('support');
    siteAs($support);
    siteApi('GET', 'site-pages')->assertForbidden();

    siteAs($owner);
    $preview = siteApi('POST', 'site-pages/preview', sitePageBody())->assertOk()->json('data');
    expect($preview['html'])->toContain('noindex')->and($preview['seo']['checks'])->toBeArray();

    $id = siteApi('POST', 'site-pages', sitePageBody())->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
    siteApi('POST', 'site-pages', sitePageBody())->assertStatus(422)->assertJsonPath('type', fn ($t) => str_contains((string) $t, 'slug-taken'));
    test()->get('http://app.uwh.test/api/v1/site/html/solutions/job-card-app')->assertNotFound();

    siteApi('POST', "site-pages/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
    $html = test()->get('http://app.uwh.test/api/v1/site/html/solutions/job-card-app')->assertOk()
        ->assertHeader('Content-Security-Policy', SiteRenderer::CSP)->getContent();
    expect($html)
        ->toContain('<h1>The job card app your technicians will use</h1>')
        ->toContain('"@type":"FAQPage"')->toContain('"@type":"BreadcrumbList"')
        ->toContain('<link rel="canonical" href="https://app.uwh.test/solutions/job-card-app">')
        ->toContain('index, follow')
        ->toContain('<strong>lost</strong>')
        ->not->toContain('<script>alert')->not->toContain('javascript:');
    siteApi('DELETE', "site-pages/{$id}")->assertStatus(409);
});

it('refuses blocks that do not fit, and links that leave the site unsafely', function (): void {
    siteAs(siteStaff('admin'));
    siteApi('POST', 'site-pages', sitePageBody(['blocks' => [['type' => 'video']]]))->assertStatus(422);
    siteApi('POST', 'site-pages', sitePageBody(['blocks' => [['type' => 'cta', 'title' => 'Go', 'url' => 'javascript:alert(1)']]]))->assertStatus(422);
    siteApi('POST', 'site-pages', sitePageBody(['blocks' => [['type' => 'faq', 'items' => []]]]))->assertStatus(422);
    $page = siteApi('POST', 'site-pages', sitePageBody(['title' => '<b>Bold</b> job card app for South African firms']))->assertCreated()->json('data');
    expect($page['title'])->toBe('Bold job card app for South African firms');
});

it('scores search and answer readiness in plain checks', function (): void {
    siteAs(siteStaff('owner'));
    $seo = siteApi('POST', 'site-pages/preview', sitePageBody())->json('data.seo');
    $byKey = collect($seo['checks'])->keyBy('key');
    expect($byKey['title']['ok'])->toBeTrue()->and($byKey['faq']['ok'])->toBeTrue()->and($byKey['cta']['ok'])->toBeTrue()
        ->and($byKey['keyword']['ok'])->toBeTrue()->and($byKey['length']['ok'])->toBeFalse()->and($seo['score'])->toBeLessThan(100);
});

it('lists published pages in the sitemap, robots and llms.txt, and the blog front page', function (): void {
    HqSitePage::query()->create(['kind' => 'blog', 'slug' => 'whatsapp-for-business', 'title' => 'WhatsApp for business in South Africa', 'description' => 'How to run client requests from WhatsApp.',
        'blocks' => [['type' => 'hero', 'title' => 'WhatsApp for business', 'eyebrow' => '', 'accent' => '', 'body' => '', 'cta_label' => '', 'cta_url' => '']], 'status' => 'published', 'published_at' => now()]);
    HqSitePage::query()->create(['kind' => 'blog', 'slug' => 'draft-post', 'title' => 'Draft', 'description' => 'Not yet.', 'blocks' => [], 'status' => 'review']);

    $sitemap = test()->get('http://app.uwh.test/api/v1/site/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
    expect($sitemap)->toContain('https://app.uwh.test/blog/whatsapp-for-business')->not->toContain('draft-post');
    expect(test()->get('http://app.uwh.test/api/v1/site/robots.txt')->getContent())->toContain('Sitemap: https://app.uwh.test/sitemap.xml')->toContain('ClaudeBot');
    expect(test()->get('http://app.uwh.test/api/v1/site/llms.txt')->getContent())->toContain('WhatsApp for business in South Africa')->not->toContain('Draft');
    $blog = test()->get('http://app.uwh.test/api/v1/site/html/blog')->assertOk()->getContent();
    expect($blog)->toContain('/blog/whatsapp-for-business')->not->toContain('draft-post')->toContain('"@type":"Blog"');
    test()->get('http://app.uwh.test/api/v1/site/html/blog/draft-post')->assertNotFound();
});
