<?php

declare(strict_types=1);

namespace App\Modules\Approvals\Services;

use App\Modules\Approvals\Contracts\ApprovalCover;
use App\Modules\Approvals\Models\ApprovalRule;
use App\Modules\Approvals\Models\Cover;
use App\Modules\Approvals\Models\Decision;
use App\Modules\Approvals\Permissions;
use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\People;
use App\Support\Dates\SaDate;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Setting and ending approval cover (Batch C, ADR-0171). Each person sets
 * their own; anything already waiting for them goes to the cover when the
 * cover starts (today, or at the first reminder after it starts).
 */
final readonly class CoverSettings implements ApprovalCover
{
    public function __construct(
        private ApprovalAccess $access,
        private Approvals $approvals,
        private People $people,
        private AuditTrail $audit,
    ) {}

    /**
     * My covers from today on, whom I'm covering for now, and whether I decide approvals at all.
     *
     * @return array{covers: list<array<string, mixed>>, covering: list<array<string, mixed>>, is_approver: bool, colleagues: list<array{id: string, name: string}>}
     */
    public function mine(): array
    {
        $me = $this->access->me();
        $today = SaDate::todayString();
        $mine = Cover::query()->where('user_id', $me)->whereNull('cancelled_at')->whereDate('ends_on', '>=', $today)->orderBy('starts_on')->get();
        $covering = Cover::query()->where('cover_user_id', $me)->whereNull('cancelled_at')->whereDate('ends_on', '>=', $today)->orderBy('starts_on')->get();
        $names = $this->people->names(array_values(array_unique([...$mine->pluck('cover_user_id')->all(), ...$covering->pluck('user_id')->all()])));
        $row = static fn (Cover $c, string $who): array => ['id' => $c->id, 'user_id' => $c->user_id, 'cover_user_id' => $c->cover_user_id, 'name' => $names[$who] ?? null,
            'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(), 'note' => $c->note,
            'active' => $c->starts_on->toDateString() <= $today && $c->ends_on->toDateString() >= $today];

        return [
            'covers' => array_values($mine->map(fn (Cover $c): array => $row($c, $c->cover_user_id))->all()),
            'covering' => array_values($covering->map(fn (Cover $c): array => $row($c, $c->user_id))->all()),
            'is_approver' => $this->decidesApprovals($me, null) || array_filter($this->access->companies(Permissions::CREATE), fn (string $c): bool => $this->decidesApprovals($me, $c)) !== [],
            'colleagues' => array_values(array_filter($this->people->colleagues(), static fn (array $p): bool => $p['id'] !== $me)),
        ];
    }

    /**
     * "While I'm away, send my approvals to X", from one day to another.
     *
     * @param  array{cover_user_id: string, starts_on: string, ends_on: string, note?: string|null}  $data
     * @return array<string, mixed>
     */
    public function set(array $data): array
    {
        $me = $this->access->me();
        $today = SaDate::todayImmutable();
        $from = CarbonImmutable::parse($data['starts_on'], 'UTC');
        $to = CarbonImmutable::parse($data['ends_on'], 'UTC');
        if ($data['cover_user_id'] === $me) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone else to decide while you’re away.');
        }
        if (! $this->people->isColleague($data['cover_user_id'])) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Choose someone from your team.');
        }
        if ($to->lt($today)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The last day has passed. Choose dates from today on.');
        }
        if ($to->lt($from)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'The last day can’t be before the first day.');
        }
        if ($from->diffInDays($to) > 366) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'Cover can last at most a year. Set it again after that.');
        }
        $cover = DB::transaction(function () use ($me, $from, $to, $data): Cover {
            // Two presses at once: one person's covers are set one at a time.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['approval-cover:'.$me]);
            $clash = Cover::query()->where('user_id', $me)->whereNull('cancelled_at')
                ->whereDate('starts_on', '<=', $to->toDateString())->whereDate('ends_on', '>=', $from->toDateString())->first();
            if ($clash instanceof Cover) {
                $name = $this->people->names([$clash->cover_user_id])[$clash->cover_user_id] ?? 'someone';
                throw new ProblemException(409, 'cover-clash', 'You already have cover then', "{$name} covers you from ".$clash->starts_on->format('j F').' to '.$clash->ends_on->format('j F Y').'. End that one first, or choose other days.');
            }
            $cover = Cover::query()->create(['user_id' => $me, 'cover_user_id' => $data['cover_user_id'], 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(),
                'note' => isset($data['note']) && trim($data['note']) !== '' ? mb_substr(trim(strip_tags($data['note'])), 0, 300) : null, 'created_by' => $me]);
            $this->audit->record('approvals.cover.set', 'approval_cover', $cover->id, null, ['after' => ['cover' => $cover->cover_user_id, 'from' => $cover->starts_on->toDateString(), 'to' => $cover->ends_on->toDateString()]]);

            return $cover;
        });
        $handed = $from->lte(SaDate::todayImmutable()) ? $this->approvals->handOverWaiting($me) : 0;

        return ['id' => $cover->id, 'cover_user_id' => $cover->cover_user_id, 'starts_on' => $cover->starts_on->toDateString(), 'ends_on' => $cover->ends_on->toDateString(),
            'note' => $cover->note, 'handed_over' => $handed];
    }

    /** Ends cover early (or removes one that hasn't started). Requests already handed over stay with both people. */
    public function end(string $id): void
    {
        $me = $this->access->me();
        $cover = Cover::query()->where('user_id', $me)->whereNull('cancelled_at')->find($id)
            ?? throw new ProblemException(404, 'not-found', 'Not found', 'That cover doesn’t exist, or it isn’t yours.');
        $cover->forceFill(['cancelled_at' => now()])->save();
        $this->audit->record('approvals.cover.ended', 'approval_cover', $cover->id, null, ['after' => ['cover' => $cover->cover_user_id]]);
    }

    public function shouldSuggest(string $userId, string $companyId, string $from, string $to): bool
    {
        if (! $this->decidesApprovals($userId, $companyId)) {
            return false;
        }

        return ! Cover::query()->where('user_id', $userId)->whereNull('cancelled_at')->whereDate('starts_on', '<=', $from)->whereDate('ends_on', '>=', $to)->exists();
    }

    /** Asked to decide in the last six months, named in a rule, or an owner or admin (the default approvers). */
    private function decidesApprovals(string $userId, ?string $companyId): bool
    {
        if (Decision::query()->where('approver_id', $userId)->where('created_at', '>=', now()->subMonths(6))->exists()) {
            return true;
        }
        if (ApprovalRule::query()->where('active', true)->whereRaw('steps::text like ?', ['%'.$userId.'%'])->exists()) {
            return true;
        }
        $owners = [...$this->people->withRole('group_owner', null), ...$this->people->withRole('group_admin', null)];
        if ($companyId !== null) {
            $owners = [...$owners, ...$this->people->withRole('company_owner', $companyId)];
        }

        return in_array($userId, $owners, true);
    }
}
