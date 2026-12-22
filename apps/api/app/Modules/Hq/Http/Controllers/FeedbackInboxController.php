<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Models\HqFeedback;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Ideas and issues from every workspace: received from cells, triaged by HQ (ADR-0033). */
final readonly class FeedbackInboxController
{
    private const STATUSES = ['new', 'planned', 'working', 'done', 'declined'];

    public function __construct(private Customers $customers, private HqAudit $audit) {}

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

        return response()->json(['data' => $items->map(fn (HqFeedback $f): array => $f->only(['id', 'kind', 'title', 'details', 'page', 'votes', 'status', 'reply']) + [
            'workspace' => $names[$f->group_id] ?? null,
            'updated_at' => $f->updated_at?->toIso8601String(),
        ])->values()->all()]);
    }

    /** HQ answers: the status and reply go back to the workspace. */
    public function answer(Request $request, string $item): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::FEATURES_MANAGE);
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)], 'reply' => ['nullable', 'string', 'max:2000']]);
        $feedback = HqFeedback::query()->findOrFail($item);
        $feedback->forceFill(['status' => $data['status'], 'reply' => $data['reply'] ?? $feedback->reply])->save();
        $this->customers->pushFeedback($feedback->group_id, $feedback->id, $feedback->status, $feedback->reply);
        $this->audit->record('hq.feedback.answered', 'feedback', $feedback->id, ['after' => ['status' => $feedback->status]]);

        return response()->json(['data' => $feedback->only(['id', 'status', 'reply'])]);
    }

    private static function staff(): HqStaff
    {
        $staff = Auth::guard('hq')->user();

        return $staff instanceof HqStaff ? $staff : throw new ProblemException(401, 'unauthenticated', 'Sign in', 'Please sign in to HQ.');
    }
}
