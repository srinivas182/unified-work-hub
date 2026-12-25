<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Http\Controllers;

use App\Modules\Feedback\Models\FeedbackItem;
use App\Modules\Feedback\Services\Contributions;
use App\Modules\Feedback\Services\Feedback;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Suggest an idea" and "Report an issue", and the group's idea board. */
final readonly class FeedbackController
{
    public function __construct(private Feedback $feedback) {}

    /** @response array{data: list<array<string, mixed>>, can_manage: bool} */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['nullable', Rule::in(FeedbackItem::KINDS)]]);
        $items = $this->feedback->list((string) ($data['kind'] ?? 'idea'));

        return response()->json(['data' => $this->present($items), 'can_manage' => $this->feedback->canManage()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(FeedbackItem::KINDS)],
            'title' => ['required', 'string', 'min:4', 'max:140'],
            'details' => ['nullable', 'string', 'max:4000'],
            'page' => ['nullable', 'string', 'max:200'],
            // "Mine is different" after we showed the ones like it (Sprint 30C).
            'different' => ['sometimes', 'boolean'],
            // Sprint 46B: "Thank me by name in What's new".
            'credit_me' => ['sometimes', 'boolean'],
        ]);
        $item = $this->feedback->submit((string) $data['kind'], (string) $data['title'], isset($data['details']) ? (string) $data['details'] : null,
            isset($data['page']) ? (string) $data['page'] : null, (bool) ($data['different'] ?? false), (bool) ($data['credit_me'] ?? false));

        return response()->json(['data' => $this->present(new Collection([$item]))[0]], 201);
    }

    /**
     * Ideas like this one, while you type (Sprint 30C).
     *
     * @response array{data: list<array{id: string, title: string, status: string, votes: int, source: string, score: float}>}
     */
    public function similar(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(FeedbackItem::KINDS)], 'q' => ['required', 'string', 'max:140']]);

        return response()->json(['data' => $this->feedback->similar((string) $data['kind'], (string) $data['q'])]);
    }

    /**
     * What's new in Unified Work Hub, from HQ (Sprint 30C).
     *
     * @response array{data: list<array{id: string, title: string, body: string, published_on: string}>}
     */
    public function changelog(): JsonResponse
    {
        $list = json_decode((string) config('uwh.changelog', '[]'), true);

        return response()->json(['data' => is_array($list) ? array_values(array_filter($list, 'is_array')) : []]);
    }

    /** Your ideas and issues, the rewards they earned and your badges (Sprint 46B). */
    public function mine(Contributions $contributions): JsonResponse
    {
        return response()->json(['data' => $contributions->mine()]);
    }

    public function vote(string $item): JsonResponse
    {
        return response()->json(['data' => $this->present(new Collection([$this->feedback->vote($this->feedback->find($item))]))[0]]);
    }

    public function answer(Request $request, string $item): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(FeedbackItem::STATUSES)], 'reply' => ['nullable', 'string', 'max:2000']]);
        $answered = $this->feedback->answer($this->feedback->find($item), (string) $data['status'], isset($data['reply']) ? (string) $data['reply'] : null);

        return response()->json(['data' => $this->present(new Collection([$answered]))[0]]);
    }

    /**
     * @param  Collection<int, FeedbackItem>  $items
     * @return list<array<string, mixed>>
     */
    private function present(Collection $items): array
    {
        $voted = $this->feedback->myVotes($items);
        $names = $this->feedback->names($items);

        return array_values($items->map(fn (FeedbackItem $i): array => [
            'id' => $i->id,
            'kind' => $i->kind,
            'title' => $i->title,
            'details' => $i->details,
            'page' => $i->page,
            'by' => $names[$i->created_by] ?? null,
            'status' => $i->status,
            'reply' => $i->reply,
            'votes' => $i->votes,
            'reward' => $i->reward_minor,
            'voted' => in_array($i->id, $voted, true),
            'created_at' => $i->created_at?->toIso8601String(),
        ])->all());
    }
}
