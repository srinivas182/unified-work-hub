<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqSitePage;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\SiteBlocks;
use App\Modules\Hq\Services\SiteIndustryPages;
use App\Modules\Hq\Services\SitePages;
use App\Modules\Hq\Services\SiteRenderer;
use App\Modules\Hq\Services\SiteSeo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** HQ → Website: pages and blog posts from blocks, a live preview, and publishing (Sprint 55C, ADR-0155). */
final readonly class SitePageController
{
    public function __construct(private SitePages $pages, private SiteRenderer $renderer) {}

    public function index(Request $request): JsonResponse
    {
        self::authorize();
        $status = $request->query('status');
        $rows = HqSitePage::query()->when(is_string($status) && in_array($status, HqSitePage::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("case status when 'review' then 0 when 'draft' then 1 when 'published' then 2 else 3 end")->orderByDesc('updated_at')->limit(300)->get();
        $counts = HqSitePage::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(['data' => $rows->map(fn (HqSitePage $p): array => SitePages::present($p))->values()->all(),
            'counts' => ['review' => (int) ($counts['review'] ?? 0), 'draft' => (int) ($counts['draft'] ?? 0), 'published' => (int) ($counts['published'] ?? 0)]]);
    }

    public function show(HqSitePage $page): JsonResponse
    {
        self::authorize();

        return response()->json(['data' => SitePages::present($page, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = self::authorize();
        $page = $this->pages->save(null, self::input($request), $staff);

        return response()->json(['data' => SitePages::present($page, true)], 201);
    }

    public function update(Request $request, HqSitePage $page): JsonResponse
    {
        $staff = self::authorize();

        return response()->json(['data' => SitePages::present($this->pages->save($page, self::input($request), $staff), true)]);
    }

    public function publish(HqSitePage $page): JsonResponse
    {
        return response()->json(['data' => SitePages::present($this->pages->publish($page, self::authorize()), true)]);
    }

    public function unpublish(HqSitePage $page): JsonResponse
    {
        return response()->json(['data' => SitePages::present($this->pages->unpublish($page, self::authorize()), true)]);
    }

    public function reject(Request $request, HqSitePage $page): JsonResponse
    {
        $staff = self::authorize();
        $note = (string) $request->validate(['note' => ['required', 'string', 'max:500']])['note'];

        return response()->json(['data' => SitePages::present($this->pages->reject($page, $staff, $note), true)]);
    }

    public function destroy(HqSitePage $page): JsonResponse
    {
        self::authorize();
        abort_if($page->status === 'published', 409, 'Unpublish the page before deleting it.');
        $page->delete();

        return response()->json(['status' => 'deleted']);
    }

    /** The page as it will look, from unsaved blocks: HTML for the preview frame, and the checks. */
    public function preview(Request $request): JsonResponse
    {
        self::authorize();
        $data = self::input($request);
        $page = new HqSitePage(['kind' => $data['kind'], 'slug' => (string) ($data['slug'] ?? 'preview'), 'title' => $data['title'], 'description' => $data['description'],
            'keyword' => $data['keyword'] ?? null, 'blocks' => SiteBlocks::normalise($data['blocks']), 'status' => 'draft']);
        $page->updated_at = now();

        return response()->json(['data' => ['html' => $this->renderer->page($page, true),
            'seo' => SiteSeo::review($page->kind, $page->slug ?: 'preview', $page->title, $page->description, $page->keyword, $page->blocks)]]);
    }

    /** @return array{kind: string, slug: string|null, title: string, description: string, keyword: string|null, blocks: mixed} */
    private static function input(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(HqSitePage::KINDS)],
            'slug' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:200'],
            'keyword' => ['nullable', 'string', 'max:120'],
            'blocks' => ['present', 'array'],
        ]);

        return ['kind' => (string) $data['kind'], 'slug' => isset($data['slug']) ? (string) $data['slug'] : null, 'title' => (string) $data['title'],
            'description' => (string) $data['description'], 'keyword' => isset($data['keyword']) ? (string) $data['keyword'] : null, 'blocks' => $data['blocks']];
    }

    /** A draft page for each industry, from the industry packs (Sprint 55E); pages HQ already has stay as they are. */
    public function industries(SiteIndustryPages $industries): JsonResponse
    {
        $staff = self::authorize();

        return response()->json(['data' => $industries->create(false, $staff)], 201);
    }

    private static function authorize(): HqStaff
    {
        $staff = Auth::guard('hq')->user();
        abort_unless($staff instanceof HqStaff, 401);
        HqAccess::authorize($staff, HqAccess::SITE_MANAGE);

        return $staff;
    }
}
