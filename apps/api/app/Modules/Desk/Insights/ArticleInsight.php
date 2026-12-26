<?php

declare(strict_types=1);

namespace App\Modules\Desk\Insights;

use App\Modules\Desk\Models\Article;
use App\Modules\Desk\Permissions;
use App\Modules\Identity\Contracts\Access;
use App\Support\Insights\Insight;
use App\Support\Insights\ModuleInsight;
use Illuminate\Database\Eloquent\Builder;

/** Help articles: published, drafts to check, how often they're read and found helpful, most read (Sprint 53D, ADR-0146). */
final readonly class ArticleInsight implements ModuleInsight
{
    public function __construct(private Access $access) {}

    public function module(): string
    {
        return 'desk-articles';
    }

    public function switchKey(): string
    {
        return 'desk';
    }

    public function insights(?string $companyId): array
    {
        $allowed = [];
        foreach ([Permissions::ARTICLES, Permissions::SETTINGS, 'work.job.view'] as $p) {
            foreach ($this->access->companiesWhere($p) as $c) {
                if (! $this->access->isGuestIn($c)) {
                    $allowed[] = $c;
                }
            }
        }
        $companies = Insight::companies(array_values(array_unique($allowed)), $companyId, 'You can’t see help articles here.');
        $base = fn (): Builder => Article::query()->whereIn('company_id', $companies);
        $published = fn (): Builder => $base()->where('status', Article::PUBLISHED);
        $yes = (int) $published()->sum('helpful_yes');
        $no = (int) $published()->sum('helpful_no');
        $top = $published()->orderByDesc('views')->limit(6)->get(['title', 'views']);

        return [
            'kpis' => [
                Insight::kpi('published', 'Published', $published()->count(), link: '/desk/articles'),
                Insight::kpi('drafts', 'Drafts to check', $drafts = $base()->where('status', Article::DRAFT)->count(), tone: $drafts > 0 ? 'warn' : 'neutral', hint: 'Written by AI or staff; a person publishes'),
                Insight::kpi('views', 'Times read', (int) $published()->sum('views')),
                Insight::target(Insight::kpi('helpful', 'Found it helpful', $yes + $no > 0 ? (int) round($yes / ($yes + $no) * 100) : null, 'percent', $yes + $no > 0 && $yes / ($yes + $no) < 0.8 ? 'warn' : 'good', hint: ($yes + $no).' answers'), 80),
            ],
            'series' => ['title' => 'Articles published each week', 'unit' => 'articles', 'points' => Insight::weekly($published(), 'published_at')],
            'breakdown' => $top->isNotEmpty() ? ['title' => 'Most read', 'kind' => 'ranked',  'items' => array_values($top->map(fn (Article $a): array => ['label' => $a->title, 'value' => $a->views])->all())] : null,
        ];
    }
}
