<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Http\Controllers;

use App\Modules\Approvals\Http\Presenters\ApprovalPresenter;
use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Approvals\Models\Decision;
use App\Modules\Approvals\Services\Approvals;
use App\Modules\Approvals\Services\QuickApprovals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The page behind the email link: see the request, approve or reject. No sign-in. */
final readonly class QuickApprovalController
{
    public function __construct(private QuickApprovals $quick, private Approvals $approvals, private ApprovalPresenter $presenter) {}

    /** @response array{data: array<string, mixed>} */
    public function show(string $token): JsonResponse
    {
        return response()->json(['data' => $this->quick->withToken($token, fn (Decision $d, ApprovalRequest $r): array => $this->presenter->quick($r, $d))]);
    }

    /** @response array{status: string} */
    public function decide(Request $request, string $token): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'comment' => ['nullable', 'required_if:decision,reject', 'string', 'max:2000']]);
        $status = $this->quick->withToken($token, fn (Decision $d): string => $this->approvals
            ->decide($d, $data['decision'] === 'approve', 'email', $data['comment'] ?? null, $request->ip())->status);

        return response()->json(['status' => $status]);
    }
}
