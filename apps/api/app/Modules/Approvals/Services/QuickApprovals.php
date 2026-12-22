<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Approvals\Models\Decision;
use App\Modules\Identity\Contracts\People;
use App\Modules\Organisation\Contracts\Organisations;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantContextManager;

/**
 * Deciding without signing in: the personal link from the email, or the
 * buttons on WhatsApp (where the sender's number must also be the approver's
 * verified number). Only for amounts the rule allows; bigger ones need the app.
 */
final readonly class QuickApprovals
{
    public function __construct(
        private TenantContextManager $tenancy,
        private Organisations $organisations,
        private Approvals $approvals,
        private People $people,
    ) {}

    /**
     * @template T
     *
     * @param  \Closure(Decision, ApprovalRequest): T  $work
     * @return T
     */
    public function withToken(string $token, \Closure $work, bool $mustBeOpen = true): mixed
    {
        $context = $this->tenancy->current() ?? throw new \LogicException('No workspace.');
        $hash = strlen($token) === 40 ? hash('sha256', $token) : null;
        // Find whose link it is first, then act as that person (for row-level security and history).
        $approverId = $hash === null ? null : $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds()),
            fn (): ?string => Decision::query()->where('token_hash', $hash)->value('approver_id'));
        if ($hash === null || ! is_string($approverId)) {
            throw new ProblemException(404, 'link-not-found', 'Link not found', 'This approval link isn’t valid. Use the newest email, or open the app.');
        }

        return $this->tenancy->run(new TenantContext($context->groupId, $this->organisations->companyIds(), $approverId), function () use ($hash, $work, $mustBeOpen): mixed {
            $decision = Decision::query()->where('token_hash', $hash)->first();
            $request = $decision !== null ? ApprovalRequest::query()->find($decision->request_id) : null;
            if ($decision === null || $request === null) {
                throw new ProblemException(404, 'link-not-found', 'Link not found', 'This approval link isn’t valid. Use the newest email, or open the app.');
            }
            if ($mustBeOpen) {
                if ($request->status !== 'pending' || $decision->status !== 'waiting') {
                    throw new ProblemException(409, 'already-decided', 'Already decided', $request->status === 'pending'
                        ? 'You’ve already answered, or someone else approved this step.'
                        : 'This request is already '.$request->status.'. Nothing more to do.');
                }
                if ($decision->token_expires_at === null || $decision->token_expires_at->isPast()) {
                    throw new ProblemException(410, 'expired', 'Link expired', 'This link has expired. Open the app to decide.');
                }
                if (! $request->quickAllowed()) {
                    throw new ProblemException(403, 'app-only', 'Open the app', 'Amounts this size must be approved in the app, signed in.');
                }
            }

            return $work($decision, $request);
        });
    }

    /** @return array{status: string, message: string} */
    public function fromWhatsApp(string $payload, string $phone): array
    {
        if (preg_match('/^uwh:apr:([A-Za-z0-9]{40}):([ar])$/', $payload, $m) !== 1) {
            return ['status' => 'ignored', 'message' => ''];
        }
        try {
            return $this->withToken($m[1], function (Decision $decision, ApprovalRequest $request) use ($m, $phone): array {
                $verified = $this->people->verifiedPhones([$decision->approver_id])[$decision->approver_id] ?? null;
                if ($verified === null || preg_replace('/\D/', '', $verified) !== preg_replace('/\D/', '', $phone)) {
                    return ['status' => 'refused', 'message' => 'This approval was sent to someone else’s number, so it can’t be answered from here. Open the app instead.'];
                }
                $approve = $m[2] === 'a';
                $request = $this->approvals->decide($decision, $approve, 'whatsapp', null, null);

                return ['status' => 'done', 'message' => ($approve ? 'Approved: ' : 'Rejected: ').$request->title.'. Thank you.'
                    .($request->status === 'pending' ? ' It now goes to the next approver.' : '')];
            });
        } catch (ProblemException $e) {
            return ['status' => 'refused', 'message' => $e->detail];
        }
    }
}
