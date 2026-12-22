<?php

declare(strict_types=1);

namespace App\Modules\Feedback\Http\Controllers;

use App\Modules\Feedback\Models\FeedbackItem;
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
        ]);
        $item = $this->feedback->submit((string) $data['kind'], (string) $data['title'], isset($data['details']) ? (string) $data['details'] : null, isset($data['page']) ? (string) $data['page'] : null);

        return response()->json(['data' => $this->present(new Collection([$item]))[0]], 201);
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
            'voted' => in_array($i->id, $voted, true),
            'created_at' => $i->created_at?->toIso8601String(),
        ])->all());
    }
}
