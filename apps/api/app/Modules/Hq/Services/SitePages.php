<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqStaff;
use App\Support\Http\ProblemException;
use Illuminate\Support\Str;

/**
 * Writing, reviewing and publishing website pages (Sprint 55C/55D). Nothing reaches the public
 * site until a person with site rights publishes it, including drafts from the AI content engine.
 */
final readonly class SitePages
{
    public function __construct(private HqAudit $audit) {}

    /**
     * @param  array{kind: string, slug?: string|null, title: string, description: string, keyword?: string|null, blocks: mixed}  $data
     */
    public function save(?HqSitePage $page, array $data, ?HqStaff $staff, string $source = 'human', ?string $topicId = null): HqSitePage
    {
        $blocks = SiteBlocks::normalise($data['blocks']);
        $kind = in_array($data['kind'], HqSitePage::KINDS, true) ? $data['kind'] : 'page';
        $slug = Str::slug((string) (($data['slug'] ?? '') !== '' ? $data['slug'] : $data['title']));
        $slug = mb_substr($slug, 0, 80);
        if ($slug === '' || in_array($slug, ['index', 'feed', 'sitemap'], true)) {
            throw new ProblemException(422, 'slug-invalid', 'Choose another web address', 'Use a few lowercase words joined by dashes.');
        }
        $taken = HqSitePage::query()->where('kind', $kind)->where('slug', $slug)->when($page !== null, fn ($q) => $q->whereKeyNot($page?->id))->exists();
        if ($taken) {
            if ($source === 'ai') {
                $slug = mb_substr($slug, 0, 70).'-'.Str::lower(Str::random(4));
            } else {
                throw new ProblemException(422, 'slug-taken', 'That web address is already used', 'Choose another web address for this page.');
            }
        }
        $values = ['kind' => $kind, 'slug' => $slug, 'title' => trim(strip_tags($data['title'])), 'description' => trim(strip_tags($data['description'])),
            'keyword' => isset($data['keyword']) && trim((string) $data['keyword']) !== '' ? trim(strip_tags((string) $data['keyword'])) : null,
            'blocks' => $blocks, 'updated_by' => $staff?->id];
        if ($page === null) {
            $page = HqSitePage::query()->create($values + ['status' => $source === 'ai' ? 'review' : 'draft', 'source' => $source, 'topic_id' => $topicId, 'created_by' => $staff?->id]);
            $this->audit->record('hq.site.page_created', 'hq_site_page', $page->id, ['kind' => $kind, 'slug' => $slug, 'source' => $source], $staff);
        } else {
            $page->update($values);
            $this->audit->record('hq.site.page_updated', 'hq_site_page', $page->id, ['slug' => $slug], $staff);
        }

        return $page;
    }

    public function publish(HqSitePage $page, ?HqStaff $staff): HqSitePage
    {
        $page->update(['status' => 'published', 'published_at' => $page->published_at ?? now(), 'review_note' => null, 'updated_by' => $staff?->id]);
        $this->audit->record('hq.site.page_published', 'hq_site_page', $page->id, ['path' => $page->path(), 'source' => $page->source], $staff);

        return $page;
    }

    public function unpublish(HqSitePage $page, HqStaff $staff): HqSitePage
    {
        $page->update(['status' => 'draft', 'updated_by' => $staff->id]);
        $this->audit->record('hq.site.page_unpublished', 'hq_site_page', $page->id, ['path' => $page->path()], $staff);

        return $page;
    }

    public function reject(HqSitePage $page, HqStaff $staff, string $note): HqSitePage
    {
        $page->update(['status' => 'rejected', 'review_note' => mb_substr(strip_tags($note), 0, 500), 'updated_by' => $staff->id]);
        $this->audit->record('hq.site.page_rejected', 'hq_site_page', $page->id, ['path' => $page->path()], $staff);

        return $page;
    }

    /** @return array<string, mixed> */
    public static function present(HqSitePage $page, bool $withBlocks = false): array
    {
        $seo = SiteSeo::review($page->kind, $page->slug, $page->title, $page->description, $page->keyword, $page->blocks);

        return [
            'id' => $page->id, 'kind' => $page->kind, 'slug' => $page->slug, 'path' => $page->path(), 'url' => SiteRenderer::origin().$page->path(),
            'title' => $page->title, 'description' => $page->description, 'keyword' => $page->keyword, 'status' => $page->status, 'source' => $page->source,
            'review_note' => $page->review_note, 'words' => SiteBlocks::wordCount($page->blocks), 'seo' => $seo,
            'published_at' => $page->published_at?->toIso8601ZuluString(), 'updated_at' => $page->updated_at->toIso8601ZuluString(),
        ] + ($withBlocks ? ['blocks' => $page->blocks] : []);
    }
}
