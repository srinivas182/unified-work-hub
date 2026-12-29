<?php

declare(strict_types=1);

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\SiteBlocks;
use App\Modules\Hq\Services\SiteIndustryPages;
use App\Modules\Hq\Services\SiteRenderer;
use App\Modules\Hq\Services\SiteSeo;
use PragmaRX\Google2FA\Google2FA;

/* Sprint 55E (ADR-0157): a website page for each industry, from the industry packs, and the brand mark. */
function industryAs(string $role): HqStaff
{
    $staff = HqStaff::create(['name' => ucfirst($role), 'email' => "{$role}@uwh.example", 'password' => 'a-very-long-hq-password', 'role' => $role]);
    $staff->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(32), 'two_factor_confirmed_at' => now()])->save();
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/sign-in',
        ['email' => $staff->email, 'password' => 'a-very-long-hq-password', 'code' => totp((string) $staff->two_factor_secret, 0)])->assertOk();

    return $staff;
}

it('builds a page for each of the 16 industries that passes the blocks and scores well', function (): void {
    expect(SiteIndustryPages::PAGES)->toHaveCount(16);
    $builder = app(SiteIndustryPages::class);
    foreach (SiteIndustryPages::PAGES as $key => $meta) {
        $pack = config("uwh.industry_packs.{$key}");
        expect($pack)->toBeArray();
        $page = $builder->build($key, $pack);
        expect(mb_strlen($page['title']))->toBeGreaterThanOrEqual(30)->toBeLessThanOrEqual(60)
            ->and($page['slug'])->toBe($meta[0]);
        $review = SiteSeo::review('page', $page['slug'], $page['title'], $page['description'], $page['keyword'], SiteBlocks::normalise($page['blocks']));
        expect($review['score'])->toBeGreaterThanOrEqual(85, "{$key} scored {$review['score']}");
    }
});

it('adds industry drafts from HQ once, leaves edited pages alone, and the command can publish', function (): void {
    industryAs('support');
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/site-pages/industries')->assertForbidden();

    industryAs('owner');
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/site-pages/industries')
        ->assertCreated()->assertJsonPath('data.created', 16);
    expect(HqSitePage::query()->where('status', 'draft')->count())->toBe(16);
    HqSitePage::query()->where('slug', 'solar-installer-software')->update(['title' => 'Our own solar page title here ok']);
    test()->withHeader('Origin', 'http://hq.uwh.test')->postJson('http://hq.uwh.test/api/v1/hq/site-pages/industries')
        ->assertCreated()->assertJsonPath('data.created', 0);
    expect(HqSitePage::query()->where('slug', 'solar-installer-software')->value('title'))->toBe('Our own solar page title here ok');

    HqSitePage::query()->delete();
    $this->artisan('hq:site-industry-pages', ['--publish' => true])->assertSuccessful();
    expect(HqSitePage::query()->where('status', 'published')->count())->toBe(16);
    $html = test()->get('http://app.uwh.test/api/v1/site/html/solutions/construction-management-software')->assertOk()->getContent();
    expect($html)->toContain('Construction management software')->toContain('FAQPage')->toContain('viewBox="0 0 64 64"');
});

it('puts the brand mark, not a letter, in the page header', function (): void {
    expect(SiteRenderer::MARK)->toContain('<svg')->toContain('#FBBF24')->not->toContain('<script');
});
