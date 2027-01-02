<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Events\ApprovalDecided;
use App\Modules\Approvals\Models\ApprovalRequest;
use App\Modules\Approvals\Models\Check;
use App\Modules\Approvals\Models\Decision;
use App\Modules\Approvals\Notifications\ApprovalNeeded;
use App\Modules\Approvals\Notifications\ApprovalOutcome;
use App\Modules\Approvals\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Modules\Inbox\Contracts\WhatsAppActions;
use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Targets\Contracts\WorkingTime;
use App\Modules\Work\Contracts\Jobs;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Asking for approval and deciding. Each step's approvers get an email with
 * a personal link, a push, and (when the amount allows quick approval and
 * they have a verified cell number) a WhatsApp with Approve and Reject buttons.
 * A step is done when one approver says yes ("any") or all of them do ("all");
 * one "no" ends the request.
 */
final readonly class Approvals
{
    public function __construct(
        private ApprovalAccess $access,
        private ApprovalRules $rules,
        private Approvers $approvers,
        private Covers $covers,
        private ApprovalLinks $links,
        private People $people,
        private Jobs $jobs,
        private WhatsAppActions $whatsapp,
        private WorkingTime $time,
        private Organisations $organisations,
        private AuditTrail $audit,
    ) {}

    /** @param array{company_id: string, subject_type: string, title: string, details?: string|null, amount?: int|null, currency?: string|null, job_id?: string|null} $data */
    public function ask(array $data): ApprovalRequest
    {
        if (! $this->access->can(Permissions::CREATE, $data['company_id'])) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'You can’t ask for approvals in this company.');
        }

        return $this->create($data, $this->access->me(), null, null, true);
    }

    /**
     * For another module (a workflow): no personal permission check; the request is made for $requestedBy.
     *
     * @param  array{company_id: string, subject_type: string, title: string, details?: string|null, amount?: int|null, currency?: string|null, job_id?: string|null}  $data
     * @param  list<string>|null  $approverIds  people who answer first when the company has no rule of its own (Sprint 26B)
     */
    public function askFor(array $data, string $requestedBy, string $sourceModule, string $sourceId, ?array $approverIds = null): ApprovalRequest
    {
        return $this->create($data, $requestedBy, $sourceModule, $sourceId, false, $approverIds);
    }

    /** A module withdrew its own request (no person to check). */
    public function withdraw(string $requestId): void
    {
        $request = ApprovalRequest::query()->find($requestId);
        if (! $request instanceof ApprovalRequest || $request->status !== 'pending') {
            return;
        }
        DB::transaction(function () use ($request): void {
            $this->skip($this->ids(Decision::query()->where('request_id', $request->id)->where('status', 'waiting')));
            $request->fill(['status' => 'cancelled', 'decided_at' => now()])->save();
        });
        ApprovalDecided::dispatch($request->group_id, $request->company_id, $request->id, 'cancelled', $request->subject_type, $request->source_module, $request->source_id, $request->job_id);
    }

    /**
     * @param  array{company_id: string, subject_type: string, title: string, details?: string|null, amount?: int|null, currency?: string|null, job_id?: string|null}  $data
     * @param  list<string>|null  $approverIds
     */
    private function create(array $data, string $requestedBy, ?string $sourceModule, ?string $sourceId, bool $checkJob, ?array $approverIds = null): ApprovalRequest
    {
        $jobId = $data['job_id'] ?? null;
        if ($jobId !== null && $checkJob) {
            $job = $this->jobs->find($jobId);
            if ($job === null || $job->companyId !== $data['company_id']) {
                throw new ProblemException(422, 'bad-job', 'Check the job', 'That job isn’t in this company, or you can’t see it.');
            }
        }
        $amount = $data['amount'] ?? null;
        $rule = $this->rules->match($data['company_id'], $data['subject_type'], $amount);
        // The asking module named who answers first (e.g. the person's manager), unless the company set its own rule for this kind.
        $named = array_values(array_filter($approverIds ?? [], fn (string $id): bool => $id !== $requestedBy));
        if ($named !== [] && ($rule === null || $rule->subject_type !== $data['subject_type'])) {
            $rule = null;
            $steps = [[
                'name' => 'Manager', 'approvers' => array_map(fn (string $id): array => ['kind' => 'user', 'id' => $id], $named), 'mode' => 'any',
                'remind_after_minutes' => 240, 'escalate_after_minutes' => 960, 'escalate_to' => [['kind' => 'role', 'role' => 'hr'], ['kind' => 'role', 'role' => 'company_owner']],
            ]];
        }
        $steps ??= $rule !== null ? $rule->steps : [[
            'name' => 'Company owner', 'approvers' => [['kind' => 'role', 'role' => 'company_owner']], 'mode' => 'any',
            'remind_after_minutes' => 240, 'escalate_after_minutes' => 960, 'escalate_to' => [['kind' => 'role', 'role' => 'group_owner']],
        ]];

        $request = DB::transaction(function () use ($data, $rule, $steps, $amount, $jobId, $requestedBy, $sourceModule, $sourceId): ApprovalRequest {
            $request = ApprovalRequest::create([
                'company_id' => $data['company_id'],
                'rule_id' => $rule?->id,
                'subject_type' => $data['subject_type'],
                'title' => $data['title'],
                'details' => $data['details'] ?? null,
                'amount' => $amount,
                'currency' => $data['currency'] ?? 'ZAR',
                'job_id' => $jobId,
                'source_module' => $sourceModule ?? ($jobId !== null ? 'work' : null),
                'source_id' => $sourceId ?? $jobId,
                'requested_by' => $requestedBy,
                'status' => 'pending',
                'current_step' => 0,
                'steps' => $steps,
                'quick_approve_limit' => $rule?->quick_approve_limit,
            ]);
            $this->openStep($request);

            return $request;
        });
        if ($jobId !== null) {
            $this->jobs->note($jobId, 'approval_requested', ['request_id' => $request->id, 'title' => $request->title, 'amount' => Money::format($request->amount, $request->currency)]);
        }

        return $request;
    }

    /** Your answer, signed in. */
    public function decideInApp(ApprovalRequest $request, bool $approve, ?string $comment, ?string $ip): ApprovalRequest
    {
        $me = $this->access->me();
        $decision = Decision::query()->where('request_id', $request->id)->where('step', $request->current_step)
            ->where('approver_id', $me)->where('status', 'waiting')->first();
        if ($decision === null || $request->status !== 'pending') {
            throw new ProblemException(409, 'not-yours', 'Nothing to decide', $request->status === 'pending'
                ? 'You’re not asked to decide this step, or you already answered.'
                : 'This request is already '.$request->status.'.');
        }

        return $this->decide($decision, $approve, 'app', $comment, $ip);
    }

    /** Records an answer from any channel and moves the request on. */
    public function decide(Decision $decision, bool $approve, string $channel, ?string $comment, ?string $ip): ApprovalRequest
    {
        $request = DB::transaction(function () use ($decision, $approve, $channel, $comment, $ip): ApprovalRequest {
            $request = ApprovalRequest::query()->lockForUpdate()->findOrFail($decision->request_id);
            $decision->refresh();
            if ($request->status !== 'pending' || $decision->status !== 'waiting' || $decision->step !== $request->current_step) {
                throw new ProblemException(409, 'already-decided', 'Already decided', 'This was already answered. Nothing more to do.');
            }
            $decision->fill(['status' => $approve ? 'approved' : 'rejected', 'channel' => $channel, 'comment' => $comment, 'ip' => $ip, 'decided_at' => now()])->save();
            Check::query()->whereKey($decision->id)->delete();
            $this->audit->record('approvals.request.decided', 'approval_request', $request->id, $request->company_id, ['after' => ['decision' => $decision->status, 'channel' => $channel]]);

            $waiting = Decision::query()->where('request_id', $request->id)->where('step', $request->current_step)->where('status', 'waiting');
            $step = $request->steps[$request->current_step];
            if (! $approve) {
                $this->skip($this->ids(clone $waiting));
                $this->finish($request, 'rejected', $decision);

                return $request;
            }
            // The away approver and their cover answer as one: whichever answers first settles it for both.
            $this->skip($this->ids((clone $waiting)->where(function (Builder $q) use ($decision): void {
                $q->where('covering_for', $decision->approver_id);
                if ($decision->covering_for !== null) {
                    $q->orWhere('approver_id', $decision->covering_for);
                }
            })));
            $stillNeeded = $step['mode'] === 'all' && ! $decision->escalated_to && (clone $waiting)->where('escalated_to', false)->exists();
            if ($stillNeeded) {
                return $request;
            }
            $this->skip($this->ids(clone $waiting));
            // Someone who approves one step and is also asked at the next one
            // (e.g. the group owner standing in for a company owner) answers once.
            while (isset($request->steps[$request->current_step + 1])) {
                $request->current_step++;
                $request->save();
                if (! $this->openStep($request, $decision->approver_id, $channel)) {
                    return $request;
                }
            }
            $this->finish($request, 'approved', $decision);

            return $request;
        });

        return $request->refresh();
    }

    public function cancel(ApprovalRequest $request): ApprovalRequest
    {
        if ($request->requested_by !== $this->access->me() && ! $this->access->can(Permissions::MANAGE, $request->company_id)) {
            throw new ProblemException(403, 'forbidden', 'Not allowed', 'Only the person who asked can cancel this.');
        }
        if ($request->status !== 'pending') {
            throw new ProblemException(409, 'already-decided', 'Already decided', 'This request is already '.$request->status.'.');
        }
        DB::transaction(function () use ($request): void {
            $this->skip($this->ids(Decision::query()->where('request_id', $request->id)->where('status', 'waiting')));
            $request->fill(['status' => 'cancelled', 'decided_at' => now()])->save();
        });
        ApprovalDecided::dispatch($request->group_id, $request->company_id, $request->id, 'cancelled', $request->subject_type, $request->source_module, $request->source_id, $request->job_id);

        return $request;
    }

    /** Sends a reminder, or after that brings in the escalation people with a summary. */
    public function chase(Decision $decision): void
    {
        $request = ApprovalRequest::query()->find($decision->request_id);
        if ($request === null || $request->status !== 'pending' || $decision->status !== 'waiting' || $decision->step !== $request->current_step) {
            Check::query()->whereKey($decision->id)->delete();

            return;
        }
        $step = $request->steps[$decision->step];
        // The approver went away after being asked: their cover gets it now (ADR-0171). They can still answer too.
        if ($decision->covering_for === null && $this->handOver($request, $decision)) {
            return;
        }
        if ($decision->reminded_at === null) {
            $token = $this->newToken($decision);
            $decision->reminded_at = now();
            $decision->save();
            $this->tell($request, $decision, $token, 'reminder');
            $at = $this->time->addMinutes($request->company_id, $decision->created_at, $step['escalate_after_minutes']);
            Check::query()->updateOrCreate(['decision_id' => $decision->id], ['group_id' => $decision->group_id, 'check_at' => $at]);

            return;
        }
        Check::query()->whereKey($decision->id)->delete();
        if ($decision->escalated_at !== null || $decision->escalated_to) {
            return;
        }
        $decision->escalated_at = now();
        $decision->save();
        $already = Decision::query()->where('request_id', $request->id)->where('step', $decision->step)->pluck('approver_id')->all();
        $waited = $this->time->minutesBetween($request->company_id, $decision->created_at, now());
        $names = $this->people->names([$decision->approver_id, $request->requested_by]);
        $summary = [
            'It has waited '.Duration::format($waited).' (working time) for '.($names[$decision->approver_id] ?? 'the approver').'.',
            'Asked by '.($names[$request->requested_by] ?? 'someone').' on '.$request->created_at->setTimezone((string) config('uwh.targets.timezone'))->format('D j M \a\t H:i').'.',
            'You can approve or reject it yourself.',
        ];
        foreach ($this->approvers->resolveWithCover($step['escalate_to'], $request->company_id, $request->requested_by) as $userId => $coveringFor) {
            if (in_array($userId, $already, true)) {
                continue;
            }
            [$extra, $token] = $this->addDecision($request, $userId, true, $coveringFor);
            $this->tell($request, $extra, $token, 'escalated', [...$summary, ...$this->coverNote($coveringFor)]);
        }
        if ($request->job_id !== null) {
            $this->jobs->note($request->job_id, 'approval_escalated', ['request_id' => $request->id, 'title' => $request->title, 'waited_minutes' => $waited]);
        }
    }

    /**
     * Asks this step's approvers. When the person who just approved the step
     * before is asked again, their approval counts here too; returns true when
     * that already settles the step.
     */
    private function openStep(ApprovalRequest $request, ?string $alreadyApproved = null, string $channel = 'app'): bool
    {
        $step = $request->steps[$request->current_step];
        // Anyone away today is replaced by their cover (ADR-0171).
        $approvers = $this->approvers->resolveWithCover($step['approvers'], $request->company_id, $request->requested_by);
        if ($alreadyApproved !== null && array_key_exists($alreadyApproved, $approvers)) {
            [$carried] = $this->addDecision($request, $alreadyApproved, false, $approvers[$alreadyApproved]);
            $carried->fill(['status' => 'approved', 'channel' => $channel, 'comment' => 'Approved at the step before.', 'decided_at' => now(), 'token_hash' => null, 'token_expires_at' => null])->save();
            unset($approvers[$alreadyApproved]);
            if ($step['mode'] !== 'all' || $approvers === []) {
                return true;
            }
        }
        foreach ($approvers as $userId => $coveringFor) {
            [$decision, $token] = $this->addDecision($request, $userId, false, $coveringFor);
            $this->tell($request, $decision, $token, 'new', $this->coverNote($coveringFor));
            $at = $this->time->addMinutes($request->company_id, CarbonImmutable::now(), $step['remind_after_minutes']);
            Check::query()->updateOrCreate(['decision_id' => $decision->id], ['group_id' => $request->group_id, 'check_at' => $at]);
        }

        return false;
    }

    /** @return array{0: Decision, 1: string} */
    private function addDecision(ApprovalRequest $request, string $userId, bool $escalated, ?string $coveringFor = null): array
    {
        $token = Str::random(40);
        $decision = Decision::create([
            'covering_for' => $coveringFor,
            'company_id' => $request->company_id,
            'request_id' => $request->id,
            'step' => $request->current_step,
            'approver_id' => $userId,
            'status' => 'waiting',
            'escalated_to' => $escalated,
            'token_hash' => hash('sha256', $token),
            'token_expires_at' => now()->addDays((int) config('uwh.approvals.link_days')),
        ]);

        return [$decision, $token];
    }

    private function newToken(Decision $decision): string
    {
        $token = Str::random(40);
        $decision->fill(['token_hash' => hash('sha256', $token), 'token_expires_at' => now()->addDays((int) config('uwh.approvals.link_days'))]);

        return $token;
    }

    /** @param list<string> $summary */
    private function tell(ApprovalRequest $request, Decision $decision, string $token, string $stage, array $summary = []): void
    {
        $names = $this->people->names([$request->requested_by]);
        $requester = $names[$request->requested_by] ?? 'Someone';
        $quick = $request->quickAllowed();
        $amount = Money::format($request->amount, $request->currency);
        $url = $quick ? $this->links->quick($request->company_id, $token) : $this->links->request($request->company_id, $request->id);
        $this->people->notify([$decision->approver_id], (new ApprovalNeeded($stage, $request->title, $amount, $requester, $request->details, $url, $quick, $summary))
            ->withBrand($this->organisations->mailBrand($request->company_id)));

        if (! $quick) {
            return;
        }
        $phone = $this->people->verifiedPhones([$decision->approver_id])[$decision->approver_id] ?? null;
        if ($phone === null || ! $this->whatsapp->available($request->company_id)) {
            return;
        }
        $what = $request->title.($amount !== '' ? " – {$amount}" : '');
        $body = ($stage === 'reminder' ? 'Reminder: ' : '')."{$requester} asks you to approve: {$what}."
            .($request->details !== null ? "\n\n".mb_strimwidth($request->details, 0, 400, '…') : '');
        $this->whatsapp->send($request->company_id, $phone, $body, [
            "uwh:apr:{$token}:a" => 'Approve',
            "uwh:apr:{$token}:r" => 'Reject',
        ], [$requester, $what]);
    }

    /**
     * Someone just set cover starting today (ADR-0171): what's waiting for them goes to their cover too.
     * Returns how many requests were handed over.
     */
    public function handOverWaiting(string $userId): int
    {
        $count = 0;
        $waiting = Decision::query()->where('approver_id', $userId)->where('status', 'waiting')->whereNull('covering_for')->get();
        foreach ($waiting as $decision) {
            $request = ApprovalRequest::query()->find($decision->request_id);
            if ($request instanceof ApprovalRequest && $request->status === 'pending' && $decision->step === $request->current_step && $this->handOver($request, $decision)) {
                $count++;
            }
        }

        return $count;
    }

    /** Adds the away approver's cover to this step, unless they're already asked. Returns true when it did. */
    private function handOver(ApprovalRequest $request, Decision $decision): bool
    {
        $cover = $this->covers->coverOf($decision->approver_id, $request->company_id, $request->requested_by);
        if ($cover === null || Decision::query()->where('request_id', $request->id)->where('step', $decision->step)->where('approver_id', $cover)->exists()) {
            return false;
        }
        $step = $request->steps[$decision->step];
        [$added, $token] = $this->addDecision($request, $cover, $decision->escalated_to, $decision->approver_id);
        $this->tell($request, $added, $token, 'new', $this->coverNote($decision->approver_id));
        $at = $this->time->addMinutes($request->company_id, CarbonImmutable::now(), $step['remind_after_minutes']);
        Check::query()->updateOrCreate(['decision_id' => $added->id], ['group_id' => $request->group_id, 'check_at' => $at]);
        Check::query()->whereKey($decision->id)->delete(); // the away person isn't chased while they're away
        $this->audit->record('approvals.request.covered', 'approval_request', $request->id, $request->company_id, ['after' => ['for' => $decision->approver_id, 'cover' => $cover]]);

        return true;
    }

    /** @return list<string> a line for the cover's message */
    private function coverNote(?string $coveringFor): array
    {
        if ($coveringFor === null) {
            return [];
        }
        $name = $this->people->names([$coveringFor])[$coveringFor] ?? 'a colleague';

        return ["You’re deciding for {$name} while they’re away."];
    }

    /**
     * @param  Builder<Decision>  $query
     * @return list<string>
     */
    private function ids(Builder $query): array
    {
        return array_values(array_map(strval(...), $query->pluck('id')->all()));
    }

    /** @param list<string> $ids */
    private function skip(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        Decision::query()->whereIn('id', $ids)->update(['status' => 'skipped', 'updated_at' => now()]);
        Check::query()->whereIn('decision_id', $ids)->delete();
    }

    private function finish(ApprovalRequest $request, string $status, Decision $last): void
    {
        $request->fill(['status' => $status, 'decided_at' => now()])->save();
        $names = $this->people->names([$last->approver_id]);
        $by = $names[$last->approver_id] ?? 'Someone';
        $this->people->notify([$request->requested_by], (new ApprovalOutcome($status, $request->title, $by, $last->comment, $this->links->request($request->company_id, $request->id)))
            ->withBrand($this->organisations->mailBrand($request->company_id)));
        if ($request->job_id !== null) {
            $this->jobs->note($request->job_id, 'approval_'.$status, ['request_id' => $request->id, 'title' => $request->title, 'by' => $by, 'channel' => $last->channel]);
        }
        DB::afterCommit(fn () => ApprovalDecided::dispatch($request->group_id, $request->company_id, $request->id, $status, $request->subject_type, $request->source_module, $request->source_id, $request->job_id));
    }
}
