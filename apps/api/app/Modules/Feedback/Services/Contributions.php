<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Services;

use App\Modules\Feedback\Models\FeedbackItem;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * What a person has given and got back (Sprint 46B, ADR-0132): their ideas
 * and issues, the rewards they earned, and badges worked out from them.
 * Badges aren't stored; they follow from the items, so they can't drift.
 */
final readonly class Contributions
{
    /** Statuses that mean HQ took it on. */
    private const ACCEPTED = ['planned', 'working', 'done'];

    /** Badge key => [name, what earns it]. */
    public const BADGES = [
        'first_step' => ['First step', 'Shared your first idea or issue'],
        'idea_planned' => ['Idea maker', 'One of your ideas was planned'],
        'idea_shipped' => ['Shipped it', 'One of your ideas is now in the product'],
        'bug_finder' => ['Bug finder', 'You reported an issue we fixed or are fixing'],
        'bug_hunter' => ['Bug hunter', 'Five of your issues were taken on'],
        'crowd_favourite' => ['Crowd favourite', 'An idea of yours got 10 votes'],
        'top_contributor' => ['Top contributor', 'Ten of your ideas and issues were taken on'],
    ];

    public function __construct(private AuthFactory $auth) {}

    /** @return array<string, mixed> */
    public function mine(): array
    {
        $me = (string) $this->auth->guard()->id();
        $items = FeedbackItem::query()->where('created_by', $me)->latest()->get();
        $accepted = $items->filter(fn (FeedbackItem $i): bool => in_array($i->status, self::ACCEPTED, true));
        $ideas = $accepted->where('kind', 'idea');
        $issues = $accepted->where('kind', 'issue');
        $earned = [
            'first_step' => $items->isNotEmpty(),
            'idea_planned' => $ideas->isNotEmpty(),
            'idea_shipped' => $ideas->where('status', 'done')->isNotEmpty(),
            'bug_finder' => $issues->isNotEmpty(),
            'bug_hunter' => $issues->count() >= 5,
            'crowd_favourite' => $items->where('kind', 'idea')->contains(fn (FeedbackItem $i): bool => $i->votes >= 10),
            'top_contributor' => $accepted->count() >= 10,
        ];

        return [
            'counts' => ['shared' => $items->count(), 'taken_on' => $accepted->count(), 'shipped' => $accepted->where('status', 'done')->count()],
            'rewards_minor' => (int) $items->sum('reward_minor'),
            'badges' => array_values(array_map(fn (string $key): array => ['key' => $key, 'name' => self::BADGES[$key][0], 'why' => self::BADGES[$key][1], 'earned' => $earned[$key]], array_keys(self::BADGES))),
            'credited' => $items->whereNotNull('credit_name')->where('status', 'done')->count(),
            'items' => array_values($items->take(50)->map(fn (FeedbackItem $i): array => ['id' => $i->id, 'kind' => $i->kind, 'title' => $i->title, 'status' => $i->status,
                'votes' => $i->votes, 'reward_minor' => $i->reward_minor, 'credit_name' => $i->credit_name, 'created_at' => $i->created_at?->toIso8601String()])->all()),
        ];
    }
}
