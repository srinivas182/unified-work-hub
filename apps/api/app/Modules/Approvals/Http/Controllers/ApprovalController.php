<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http\Controllers;

use App\Modules\Approvals\Http\Presenters\ApprovalPresenter;
use App\Modules\Approvals\Permissions;
use App\Modules\Approvals\Services\ApprovalAccess;
use App\Modules\Approvals\Services\ApprovalQuery;
use App\Modules\Approvals\Services\Approvals;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Asking for approval and deciding, signed in. */
final readonly class ApprovalController
{
    public function __construct(private Approvals $approvals, private ApprovalAccess $access, private ApprovalPresenter $presenter, private ApprovalQuery $query) {}

    /**
     * `show=waiting` (for me to decide, default), `mine` (I asked), `all` (that I can see).
     * Optional `job_id`, `status`, `company_id`.
     *
     * @response array{data: list<array<string, mixed>>, waiting_count: int}
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'show' => ['nullable', 'in:waiting,mine,all'],
            'status' => ['nullable', 'in:pending,approved,rejected,cancelled'],
            'company_id' => ['nullable', 'uuid'],
            'job_id' => ['nullable', 'uuid'],
        ]);
        $me = $this->access->me();

        return response()->json([
            'data' => $this->presenter->list($this->query->list($data), $me),
            'waiting_count' => $this->query->waitingCount(),
        ]);
    }

    /** Ask for approval: a quote, purchase, expense… with an amount in cents (minor units). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid'],
            'subject_type' => ['required', 'in:'.implode(',', Permissions::SUBJECT_TYPES)],
            'title' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:5000'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:99999999999999'],
            'currency' => ['nullable', 'string', 'size:3'],
            'job_id' => ['nullable', 'uuid'],
        ]);
        $created = $this->approvals->ask([
            'company_id' => (string) $data['company_id'],
            'subject_type' => (string) $data['subject_type'],
            'title' => (string) $data['title'],
            'details' => isset($data['details']) ? (string) $data['details'] : null,
            'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'job_id' => isset($data['job_id']) ? (string) $data['job_id'] : null,
        ]);

        return response()->json(['data' => $this->presenter->detail($created->load('decisions'), $this->access->me())], 201);
    }

    /** @response array{data: array<string, mixed>} */
    public function show(string $approval): JsonResponse
    {
        return response()->json(['data' => $this->presenter->detail($this->access->request($approval)->load('decisions'), $this->access->me())]);
    }

    /** Approve or reject (`decision`: approve|reject), with an optional comment. */
    public function decide(Request $request, string $approval): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'comment' => ['nullable', 'required_if:decision,reject', 'string', 'max:2000']]);
        $done = $this->approvals->decideInApp($this->access->request($approval), $data['decision'] === 'approve', $data['comment'] ?? null, $request->ip());

        return response()->json(['data' => $this->presenter->detail($done->load('decisions'), $this->access->me())]);
    }

    /**
     * Approve several at once.
     *
     * Each one is checked and decided on its own, exactly as if approved one
     * by one; one that can't be approved doesn't stop the others. Rejecting
     * always needs a reason, so it stays one at a time.
     *
     * @response array{data: list<array{id: string, ok: bool, detail: string|null}>}
     */
    public function decideMany(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:50'],
            'ids.*' => ['uuid', 'distinct'],
        ]);
        $results = [];
        foreach ($data['ids'] as $id) {
            $id = (string) $id;
            try {
                $this->approvals->decideInApp($this->access->request($id), true, null, $request->ip());
                $results[] = ['id' => $id, 'ok' => true, 'detail' => null];
            } catch (ProblemException $e) {
                $results[] = ['id' => $id, 'ok' => false, 'detail' => $e->detail];
            }
        }

        return response()->json(['data' => $results]);
    }

    public function cancel(string $approval): JsonResponse
    {
        $done = $this->approvals->cancel($this->access->request($approval));

        return response()->json(['data' => $this->presenter->detail($done->load('decisions'), $this->access->me())]);
    }
}
