<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqReward;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\Billing\Rewards;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Support\Http\ProblemException;
use App\Support\Text\Similar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Ideas and issues from every workspace: received from cells, triaged by HQ (ADR-0033). */
final readonly class FeedbackInboxController
{
    private const STATUSES = ['new', 'planned', 'working', 'done', 'declined'];

    public function __construct(private Customers $customers, private HqAudit $audit, private Rewards $rewards) {}

    /** A cell sends (or updates) an idea or issue. Only the cell hosting the group may. */
    public function receive(Request $request, string $item): JsonResponse
    {
        $data = $request->validate([
            'group_id' => ['required', 'uuid'],
            'kind' => ['required', 'in:idea,issue'],
            'title' => ['required', 'string', 'max:140'],
            'details' => ['nullable', 'string', 'max:4000'],
            'page' => ['nullable', 'string', 'max:200'],
            'votes' => ['required', 'integer', 'min:0'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'credit' => ['nullable', 'string', 'max:120'],
        ]);
        $cell = (string) $request->attributes->get('uwh.key_id');
        $customer = $this->customers->find((string) $data['group_id']);
        if ($customer === null || $customer->cell !== $cell) {
            throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can send its feedback.');
        }
        $existing = HqFeedback::query()->find($item);
        if ($existing !== null && $existing->group_id !== $data['group_id']) {
            throw new ProblemException(409, 'wrong-group', 'Not this group’s', 'This item belongs to another group.');
        }
        HqFeedback::query()->updateOrCreate(['id' => $item], [
            'group_id' => $data['group_id'],
            'cell' => $cell,
            'kind' => $data['kind'],
            'title' => $data['title'],
            'details' => $data['details'] ?? null,
            'page' => $data['page'] ?? null,
            'votes' => (int) $data['votes'],
            'credit' => isset($data['credit']) ? trim(strip_tags((string) $data['credit'])) : null,
        ] + ($existing === null ? ['status' => $data['status']] : []));

        return response()->json(['status' => 'received']);
    }

    /** @response array{data: list<array<string, mixed>>} */
    public function index(Request $request): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);
        $data = $request->validate(['kind' => ['nullable', 'in:idea,issue'], 'status' => ['nullable', Rule::in(self::STATUSES)]]);
        $items = HqFeedback::query()
            ->when(isset($data['kind']), fn ($q) => $q->where('kind', $data['kind']))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByRaw("case when status in ('done', 'declined') then 1 else 0 end")->orderByDesc('votes')->orderByDesc('updated_at')->limit(200)->get();
        $names = [];
        foreach ($items->pluck('group_id')->unique() as $groupId) {
            $names[(string) $groupId] = $this->customers->find((string) $groupId)?->name;
        }

        $rewarded = HqReward::query()->whereIn('feedback_id', $items->pluck('id'))->whereIn('kind', ['idea', 'bug'])->pluck('amount_minor', 'feedback_id')->map(fn (mixed $v): int => (int) $v)->all();
        $merged = HqFeedback::query()->whereIn('merged_into', $items->pluck('id'))->selectRaw('merged_into, count(*) as n, sum(votes) as v')->groupBy('merged_into')->get()->keyBy('merged_into');

        return response()->json(['data' => $items->map(fn (HqFeedback $f): array => $f->only(['id', 'kind', 'title', 'details', 'page', 'votes', 'status', 'reply', 'merged_into', 'credit']) + [
            'workspace' => $names[$f->group_id] ?? null,
            'updated_at' => $f->updated_at?->toIso8601String(),
            // Asked for by other workspaces too, and how many votes in all (Sprint 30C).
            'merged' => (int) ($merged[$f->id]->n ?? 0),
            'reward' => $rewarded[$f->id] ?? null,
            'total_votes' => $f->votes + (int) ($merged[$f->id]->v ?? 0),
            // Likely the same as these: merge them so every voter hears the outcome.
            'alike' => $items->filter(fn (HqFeedback $o): bool => $o->id !== $f->id && $o->kind === $f->kind && $o->merged_into === null && $f->merged_into === null
                && Similar::score($f->title, $o->title) >= Similar::THRESHOLD)->pluck('id')->values()->all(),
        ])->values()->all()]);
    }

    /** HQ answers: the status and reply go back to the workspace. */
    public function answer(Request $request, string $item): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::FEATURES_MANAGE);
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)], 'reply' => ['nullable', 'string', 'max:2000']]);
        $feedback = HqFeedback::query()->findOrFail($item);
        $feedback->forceFill(['status' => $data['status'], 'reply' => $data['reply'] ?? $feedback->reply])->save();
        // Sprint 30D: an accepted idea or confirmed bug earns its workspace a reward, once.
        $reward = $this->rewards->earn($feedback);
        // The same answer goes to every workspace that asked for it (Sprint 30C).
        foreach ([$feedback, ...HqFeedback::query()->where('merged_into', $feedback->id)->get()->all()] as $f) {
            if ($f->id !== $feedback->id) {
                $f->forceFill(['status' => $feedback->status, 'reply' => $feedback->reply])->save();
            }
            $this->customers->pushFeedback($f->group_id, $f->id, $feedback->status, $feedback->reply, $f->id === $feedback->id ? $reward : null);
        }
        $this->audit->record('hq.feedback.answered', 'feedback', $feedback->id, ['after' => ['status' => $feedback->status]]);

        return response()->json(['data' => $feedback->only(['id', 'status', 'reply'])]);
    }

    /** Marks an item as the same as another (any workspace); it follows that one's answer from now on (Sprint 30C). */
    public function merge(Request $request, string $item): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::FEATURES_MANAGE);
        $data = $request->validate(['into' => ['present', 'nullable', 'uuid']]);
        $feedback = HqFeedback::query()->findOrFail($item);
        $into = isset($data['into']) ? HqFeedback::query()->findOrFail((string) $data['into']) : null;
        if ($into !== null && ($into->id === $feedback->id || $into->merged_into !== null || $into->kind !== $feedback->kind)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Merge into an idea of the same kind that isn’t merged itself.', ['errors' => ['into' => ['Choose another one.']]]);
        }
        $feedback->forceFill(['merged_into' => $into?->id])->save();
        HqFeedback::query()->where('merged_into', $feedback->id)->update(['merged_into' => $into?->id]);
        if ($into !== null && $into->status !== $feedback->status) {
            $feedback->forceFill(['status' => $into->status, 'reply' => $into->reply])->save();
            $this->customers->pushFeedback($feedback->group_id, $feedback->id, $into->status, $into->reply);
        }
        $this->audit->record('hq.feedback.merged', 'feedback', $feedback->id, ['after' => ['into' => $into?->id]]);

        return response()->json(['data' => $feedback->only(['id', 'status', 'merged_into'])]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
